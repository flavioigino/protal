<?php
declare(strict_types=1);

require_once __DIR__ . '/config.php';

/**
 * Normaliza slug do plano a partir do nome ou código vindo do Laravel Central.
 */
function nera_normalizar_slug_plano(string $valor): string
{
    $trans = iconv('UTF-8', 'ASCII//TRANSLIT//IGNORE', $valor);
    $base = strtolower(trim((string) preg_replace('/[^a-z0-9]+/i', '-', $trans !== false ? $trans : $valor), '-'));
    if ($base === '') {
        return 'plano';
    }
    if (str_contains($base, 'start')) {
        return 'start';
    }
    if (str_contains($base, 'inter')) {
        return 'inter';
    }
    if (str_contains($base, 'prime')) {
        return 'prime';
    }
    return $base;
}

/**
 * Busca planos, preços, periodicidades (mensal/anual) e lista de módulos diretamente
 * da base de dados do Nera Central (Laravel).
 *
 * Ordem de prioridade:
 * 1) Consulta direta PDO MySQL nas tabelas `planos`, `plano_modulos` e `modulos` do Laravel Central
 * 2) Cache local curto em disco (120s)
 * 3) Consumo da API pública JSON do Laravel Central: GET https://central.neraimob.com.br/api/publico/planos
 * 4) Fallback resiliente (somente se banco e API estiverem indisponíveis)
 *
 * @return array<string, array{
 *   slug:string,
 *   id_mensal:?int,
 *   id_anual:?int,
 *   nome:string,
 *   subtitulo:string,
 *   destaque:bool,
 *   disponivel_mensal:bool,
 *   disponivel_anual:bool,
 *   periodicidades:array<int,string>,
 *   periodicidade_padrao:string,
 *   mensal:string,
 *   anual:string,
 *   preco_mensal:float,
 *   preco_anual:float,
 *   modulos_qtd:string,
 *   modulos:array<int,string>
 * }>
 */
function nera_buscar_tabela_precos(): array
{
    $cacheFile = NERA_CACHE_DIR . '/central_planos_v2.json';
    $ttl = 120;

    // 1. Tentativa direta via PDO MySQL na base do Laravel Central (planos + plano_modulos + modulos)
    if (NERA_CENTRAL_DB_HOST !== '' && NERA_CENTRAL_DB_NAME !== '' && class_exists('PDO')) {
        try {
            $dsn = sprintf(
                'mysql:host=%s;port=%s;dbname=%s;charset=utf8mb4',
                NERA_CENTRAL_DB_HOST,
                NERA_CENTRAL_DB_PORT,
                NERA_CENTRAL_DB_NAME
            );
            $pdo = new PDO($dsn, NERA_CENTRAL_DB_USER, NERA_CENTRAL_DB_PASS, [
                PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
                PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
                PDO::ATTR_TIMEOUT => 3,
            ]);

            $stmt = $pdo->query(
                "SELECT id, nome, periodicidade, subtitulo, valor_centavos
                 FROM planos
                 WHERE ativo = 1
                 ORDER BY valor_centavos ASC"
            );
            $rows = $stmt ? $stmt->fetchAll() : [];

            if (!empty($rows)) {
                // Busca todos os módulos ativos vinculados a cada plano via tabela pivô plano_modulos
                $modulosPorPlanoId = [];
                try {
                    $stmtMod = $pdo->query(
                        "SELECT pm.plano_id, m.nome
                         FROM plano_modulos pm
                         INNER JOIN modulos m ON m.id = pm.modulo_id
                         WHERE m.ativo = 1
                         ORDER BY m.nome ASC"
                    );
                    foreach (($stmtMod ? $stmtMod->fetchAll() : []) as $mRow) {
                        $pid = (int) $mRow['plano_id'];
                        $mNome = trim((string) ($mRow['nome'] ?? ''));
                        if ($mNome !== '') {
                            $modulosPorPlanoId[$pid][] = $mNome;
                        }
                    }
                } catch (\Throwable $e) {
                    // Continua mesmo se a tabela de módulos não existir em um ambiente antigo
                }

                $mapa = [];
                foreach ($rows as $row) {
                    $pid = (int) $row['id'];
                    $nome = trim((string) $row['nome']);
                    $slug = nera_normalizar_slug_plano($nome);
                    if (!isset($mapa[$slug])) {
                        $mapa[$slug] = [
                            'slug' => $slug,
                            'id_mensal' => null,
                            'id_anual' => null,
                            'nome' => $nome,
                            'subtitulo' => trim((string) ($row['subtitulo'] ?? '')),
                            'destaque' => $slug === 'inter',
                            'disponivel_mensal' => false,
                            'disponivel_anual' => false,
                            'periodicidades' => [],
                            'periodicidade_padrao' => 'anual',
                            'mensal' => '',
                            'anual' => '',
                            'preco_mensal' => 0.0,
                            'preco_anual' => 0.0,
                            'modulos_qtd' => '0 módulos',
                            'modulos' => [],
                        ];
                    }

                    $valor = round(((int) $row['valor_centavos']) / 100, 2);
                    $fmt = number_format($valor, 2, ',', '.');
                    $per = strtolower(trim((string) ($row['periodicidade'] ?? 'mensal')));

                    if ($per === 'anual') {
                        $mapa[$slug]['id_anual'] = $pid;
                        $mapa[$slug]['disponivel_anual'] = true;
                        $mapa[$slug]['anual'] = $fmt;
                        $mapa[$slug]['preco_anual'] = $valor;
                        if (!in_array('anual', $mapa[$slug]['periodicidades'], true)) {
                            $mapa[$slug]['periodicidades'][] = 'anual';
                        }
                    } else {
                        $mapa[$slug]['id_mensal'] = $pid;
                        $mapa[$slug]['disponivel_mensal'] = true;
                        $mapa[$slug]['mensal'] = $fmt;
                        $mapa[$slug]['preco_mensal'] = $valor;
                        if (!in_array('mensal', $mapa[$slug]['periodicidades'], true)) {
                            $mapa[$slug]['periodicidades'][] = 'mensal';
                        }
                    }

                    if ($mapa[$slug]['subtitulo'] === '' && !empty($row['subtitulo'])) {
                        $mapa[$slug]['subtitulo'] = trim((string) $row['subtitulo']);
                    }

                    foreach ($modulosPorPlanoId[$pid] ?? [] as $mNome) {
                        if (!in_array($mNome, $mapa[$slug]['modulos'], true)) {
                            $mapa[$slug]['modulos'][] = $mNome;
                        }
                    }
                }

                $mapa = nera_finalizar_mapa_planos($mapa);
                @file_put_contents($cacheFile, json_encode($mapa, JSON_UNESCAPED_UNICODE));
                return $mapa;
            }
        } catch (\Throwable $e) {
            // Continua para consulta via API JSON da Central
        }
    }

    // 2. Cache quente
    if (is_file($cacheFile) && (time() - filemtime($cacheFile)) < $ttl) {
        $cached = json_decode((string) @file_get_contents($cacheFile), true);
        if (is_array($cached) && !empty($cached)) {
            return $cached;
        }
    }

    // 3. Consulta API pública JSON do Laravel Central (/api/publico/planos)
    $raw = null;
    if (function_exists('curl_init')) {
        $ch = curl_init(NERA_PLANOS_API_URL);
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_FOLLOWLOCATION => true,
            CURLOPT_TIMEOUT => 5,
            CURLOPT_CONNECTTIMEOUT => 3,
            CURLOPT_HTTPHEADER => ['Accept: application/json', 'User-Agent: NeraImobSite/2.1'],
        ]);
        $resp = curl_exec($ch);
        $code = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);
        if ($code >= 200 && $code < 300 && is_string($resp)) {
            $raw = $resp;
        }
    } else {
        $ctx = stream_context_create(['http' => ['timeout' => 5, 'header' => "Accept: application/json\r\n"]]);
        $resp = @file_get_contents(NERA_PLANOS_API_URL, false, $ctx);
        if (is_string($resp)) {
            $raw = $resp;
        }
    }

    if (is_string($raw)) {
        $json = json_decode($raw, true);
        if (is_array($json)) {
            $origemItens = [];
            if (is_array($json['prices'] ?? null) && !empty($json['prices'])) {
                $origemItens = $json['prices'];
            } elseif (is_array($json['planos'] ?? null) && !empty($json['planos'])) {
                foreach ($json['planos'] as $pl) {
                    if (!is_array($pl)) {
                        continue;
                    }
                    $k = nera_normalizar_slug_plano((string) ($pl['slug'] ?? $pl['codigo'] ?? $pl['nome'] ?? ''));
                    $origemItens[$k] = $pl;
                }
            }

            if (!empty($origemItens)) {
                $mapa = [];
                foreach ($origemItens as $rawKey => $p) {
                    if (!is_array($p)) {
                        continue;
                    }
                    $slug = nera_normalizar_slug_plano((string) ($p['slug'] ?? $p['codigo'] ?? $rawKey));
                    $nome = trim((string) ($p['nome'] ?? ucfirst($slug)));
                    $modulos = [];
                    if (is_array($p['modulos'] ?? null)) {
                        foreach ($p['modulos'] as $m) {
                            $mStr = is_array($m) ? trim((string) ($m['nome'] ?? '')) : trim((string) $m);
                            if ($mStr !== '' && !in_array($mStr, $modulos, true)) {
                                $modulos[] = $mStr;
                            }
                        }
                    }

                    $precoMensal = isset($p['preco_mensal']) ? (float) $p['preco_mensal'] : 0.0;
                    $precoAnual = isset($p['preco_anual']) ? (float) $p['preco_anual'] : 0.0;
                    $mensalFmt = !empty($p['mensal']) ? (string) $p['mensal'] : (!empty($p['preco_mensal_fmt']) ? (string) $p['preco_mensal_fmt'] : ($precoMensal > 0 ? number_format($precoMensal, 2, ',', '.') : ''));
                    $anualFmt = !empty($p['anual']) ? (string) $p['anual'] : (!empty($p['preco_anual_fmt']) ? (string) $p['preco_anual_fmt'] : ($precoAnual > 0 ? number_format($precoAnual, 2, ',', '.') : ''));

                    $dispMensal = isset($p['disponivel_mensal']) ? (bool) $p['disponivel_mensal'] : ($mensalFmt !== '' && $mensalFmt !== '0,00');
                    $dispAnual = isset($p['disponivel_anual']) ? (bool) $p['disponivel_anual'] : ($anualFmt !== '' && $anualFmt !== '0,00');
                    $periodicidades = [];
                    if ($dispMensal) {
                        $periodicidades[] = 'mensal';
                    }
                    if ($dispAnual) {
                        $periodicidades[] = 'anual';
                    }
                    if (empty($periodicidades)) {
                        $periodicidades = ['mensal', 'anual'];
                        $dispMensal = true;
                        $dispAnual = true;
                    }

                    $mapa[$slug] = [
                        'slug' => $slug,
                        'id_mensal' => isset($p['id_mensal']) ? (int) $p['id_mensal'] : (isset($p['mensal_id']) ? (int) $p['mensal_id'] : null),
                        'id_anual' => isset($p['id_anual']) ? (int) $p['id_anual'] : (isset($p['anual_id']) ? (int) $p['anual_id'] : null),
                        'nome' => $nome,
                        'subtitulo' => trim((string) ($p['subtitulo'] ?? '')),
                        'destaque' => isset($p['destaque']) ? (bool) $p['destaque'] : ($slug === 'inter'),
                        'disponivel_mensal' => $dispMensal,
                        'disponivel_anual' => $dispAnual,
                        'periodicidades' => $periodicidades,
                        'periodicidade_padrao' => $dispAnual ? 'anual' : 'mensal',
                        'mensal' => $mensalFmt,
                        'anual' => $anualFmt,
                        'preco_mensal' => $precoMensal,
                        'preco_anual' => $precoAnual,
                        'modulos_qtd' => !empty($p['modulos_qtd']) ? (string) $p['modulos_qtd'] : (count($modulos) === 1 ? '1 módulo' : (count($modulos) . ' módulos')),
                        'modulos' => $modulos,
                    ];
                }

                $mapa = nera_finalizar_mapa_planos($mapa);
                @file_put_contents($cacheFile, json_encode($mapa, JSON_UNESCAPED_UNICODE));
                return $mapa;
            }
        }
    }

    return nera_precos_padrao();
}

/**
 * Completa campos derivados (fallback cruzado anual/mensal, contagem de módulos e ordenação).
 *
 * @param array<string, array<string, mixed>> $mapa
 * @return array<string, array<string, mixed>>
 */
function nera_finalizar_mapa_planos(array $mapa): array
{
    $padrao = nera_precos_padrao();

    foreach ($mapa as $slug => &$item) {
        if (!$item['disponivel_mensal'] && $item['disponivel_anual']) {
            $item['mensal'] = $item['anual'];
            $item['preco_mensal'] = $item['preco_anual'];
        }
        if (!$item['disponivel_anual'] && $item['disponivel_mensal']) {
            $item['anual'] = $item['mensal'];
            $item['preco_anual'] = $item['preco_mensal'];
        }
        if (empty($item['modulos']) && isset($padrao[$slug]['modulos'])) {
            $item['modulos'] = $padrao[$slug]['modulos'];
        }
        if ($item['subtitulo'] === '' && isset($padrao[$slug]['subtitulo'])) {
            $item['subtitulo'] = $padrao[$slug]['subtitulo'];
        }
        $qtd = count($item['modulos']);
        $item['modulos_qtd'] = $qtd === 1 ? '1 módulo' : ($qtd . ' módulos');
        $item['periodicidade_padrao'] = !empty($item['disponivel_anual']) ? 'anual' : 'mensal';
    }
    unset($item);

    uasort($mapa, static function (array $a, array $b): int {
        $va = (float) ($a['preco_anual'] > 0 ? $a['preco_anual'] : $a['preco_mensal']);
        $vb = (float) ($b['preco_anual'] > 0 ? $b['preco_anual'] : $b['preco_mensal']);
        return $va <=> $vb;
    });

    return $mapa;
}

/**
 * Renderiza os cards de planos populados pelos dados reais do Nera Central Laravel:
 * nome do plano, subtítulo, preço, periodicidade (anual/mensal), botão POST para /contratar
 * e lista real de módulos vinculados ao plano.
 *
 * @param array<string, array<string, mixed>> $tabelaPrecos
 * @param array<int, string> $slugsFiltro Lista opcional de slugs (ex.: ['start','inter'] para corretor)
 */
function nera_render_plan_cards(array $tabelaPrecos, array $slugsFiltro = []): string
{
    $selecionados = [];
    if (!empty($slugsFiltro)) {
        foreach ($slugsFiltro as $s) {
            $key = nera_normalizar_slug_plano($s);
            if (isset($tabelaPrecos[$key])) {
                $selecionados[$key] = $tabelaPrecos[$key];
            }
        }
    }
    if (empty($selecionados)) {
        $selecionados = $tabelaPrecos;
    }

    $html = '';
    foreach ($selecionados as $slug => $plano) {
        $isPopular = !empty($plano['destaque']);
        $cardClass = $isPopular ? 'price-card popular' : 'price-card';
        $btnClass = $isPopular ? 'btn btn-yellow' : 'btn btn-green';
        $periodoPadrao = ($plano['periodicidade_padrao'] ?? 'anual') === 'mensal' ? 'mensal' : 'anual';
        $precoInicial = $periodoPadrao === 'anual'
            ? (string) ($plano['anual'] ?: $plano['mensal'])
            : (string) ($plano['mensal'] ?: $plano['anual']);
        $planoIdInicial = $periodoPadrao === 'anual'
            ? (string) ($plano['id_anual'] ?? $plano['id_mensal'] ?? '')
            : (string) ($plano['id_mensal'] ?? $plano['id_anual'] ?? '');

        $dispMensal = !empty($plano['disponivel_mensal']);
        $dispAnual = !empty($plano['disponivel_anual']);
        if ($periodoPadrao === 'anual') {
            $chargeText = $dispMensal
                ? 'Valor mensal equivalente · cobrança anual'
                : 'Plano anual · cobrança anual';
        } else {
            $chargeText = $dispAnual
                ? 'Cobrança mensal'
                : 'Plano mensal · cobrança mensal';
        }

        $modulos = is_array($plano['modulos'] ?? null) ? $plano['modulos'] : [];
        $modulosHtml = '';
        foreach ($modulos as $mod) {
            $modStr = (string) $mod;
            if (str_ends_with(trim($modStr), ':')) {
                $modulosHtml .= '<li><b>' . nera_esc($modStr) . '</b></li>';
            } else {
                $modulosHtml .= '<li>' . nera_esc($modStr) . '</li>';
            }
        }

        $nome = (string) ($plano['nome'] ?? ucfirst($slug));
        $mcount = (string) ($plano['modulos_qtd'] ?? (count($modulos) . ' módulos'));
        $subtitulo = (string) ($plano['subtitulo'] ?? '');

        $html .= '<article class="' . $cardClass . '" data-plan-card="' . nera_esc($slug) . '">'
            . '<h3 data-plan-name="' . nera_esc($slug) . '">' . nera_esc($nome) . '</h3>'
            . '<small class="mcount" data-plan-mcount="' . nera_esc($slug) . '">' . nera_esc($mcount) . '</small>'
            . '<p data-plan-subtitle="' . nera_esc($slug) . '">' . nera_esc($subtitulo) . '</p>'
            . '<div class="price"><span data-plan="' . nera_esc($slug) . '">R$ ' . nera_esc($precoInicial) . '</span> <small>/mês</small></div>'
            . '<div class="charge" data-charge="' . nera_esc($slug) . '">' . nera_esc($chargeText) . '</div>'
            . '<form method="post" action="' . nera_esc(NERA_CONTRATAR_URL) . '" class="plan-checkout-form" data-checkout-form="' . nera_esc($slug) . '">'
            . '<input type="hidden" name="plano" value="' . nera_esc($slug) . '">'
            . '<input type="hidden" name="plano_id" value="' . nera_esc($planoIdInicial) . '" data-checkout-plano-id>'
            . '<input type="hidden" name="periodo" value="' . nera_esc($periodoPadrao) . '" data-checkout-periodo>'
            . '<button type="submit" class="' . $btnClass . '" data-checkout="' . nera_esc($slug) . '" data-plan-cta="' . nera_esc($slug) . '">Testar o ' . nera_esc($nome) . ' grátis ↗</button>'
            . '</form>'
            . '<ul data-plan-modules="' . nera_esc($slug) . '">' . $modulosHtml . '</ul>'
            . '</article>';
    }

    return $html;
}

/**
 * Emite script inline com os dados reais carregados no servidor para o JS do switch Mensal/Anual
 * e hidratação contínua via API /api/publico/planos do Laravel Central.
 *
 * @param array<string, array<string, mixed>> $tabelaPrecos
 */
function nera_render_plan_bootstrap_script(array $tabelaPrecos): string
{
    $flags = JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_HEX_AMP;
    return '<script>'
        . 'window.NERA_CENTRAL_URL=' . json_encode(NERA_CENTRAL_URL, $flags) . ';'
        . 'window.NERA_PLANOS_API=' . json_encode(NERA_PLANOS_API_URL, $flags) . ';'
        . 'window.NERA_CENTRAL_PRICES=' . json_encode($tabelaPrecos, $flags) . ';'
        . '</script>';
}

function nera_precos_padrao(): array
{
    return [
        'start' => [
            'slug' => 'start',
            'id_mensal' => null,
            'id_anual' => null,
            'nome' => 'Start',
            'subtitulo' => 'Para quem está começando: vitrine e carteira organizadas',
            'destaque' => false,
            'disponivel_mensal' => true,
            'disponivel_anual' => true,
            'periodicidades' => ['mensal', 'anual'],
            'periodicidade_padrao' => 'anual',
            'mensal' => '99,99',
            'anual' => '79,99',
            'preco_mensal' => 99.99,
            'preco_anual' => 79.99,
            'modulos_qtd' => '4 módulos',
            'modulos' => ['Gestão de Imóveis', 'Gestão de Pessoas', 'Site Imobiliário', 'Gerenciador de Templates'],
        ],
        'inter' => [
            'slug' => 'inter',
            'id_mensal' => null,
            'id_anual' => null,
            'nome' => 'Inter',
            'subtitulo' => 'Para vender de forma organizada: atendimento, contratos e divulgação',
            'destaque' => true,
            'disponivel_mensal' => true,
            'disponivel_anual' => true,
            'periodicidades' => ['mensal', 'anual'],
            'periodicidade_padrao' => 'anual',
            'mensal' => '149,99',
            'anual' => '129,99',
            'preco_mensal' => 149.99,
            'preco_anual' => 129.99,
            'modulos_qtd' => '8 módulos',
            'modulos' => ['Gestão de Imóveis', 'Gestão de Pessoas', 'Site Imobiliário', 'Gerenciador de Templates', 'CRM Imobiliário', 'Gestão de Contratos', 'Integração com Portais', 'Relatórios e Indicadores'],
        ],
        'prime' => [
            'slug' => 'prime',
            'id_mensal' => null,
            'id_anual' => null,
            'nome' => 'Prime',
            'subtitulo' => 'Para administrar toda a operação: locação, finanças, comissões e pagamentos',
            'destaque' => false,
            'disponivel_mensal' => true,
            'disponivel_anual' => true,
            'periodicidades' => ['mensal', 'anual'],
            'periodicidade_padrao' => 'anual',
            'mensal' => '199,99',
            'anual' => '179,99',
            'preco_mensal' => 199.99,
            'preco_anual' => 179.99,
            'modulos_qtd' => '11 módulos',
            'modulos' => ['Gestão de Imóveis', 'Gestão de Pessoas', 'Site Imobiliário', 'Gerenciador de Templates', 'CRM Imobiliário', 'Gestão de Contratos', 'Integração com Portais', 'Relatórios e Indicadores', 'Gestão de Locações', 'Gestão Financeira', 'Gestão de Comissões'],
        ],
    ];
}

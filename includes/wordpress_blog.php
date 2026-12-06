<?php
declare(strict_types=1);

require_once __DIR__ . '/config.php';

/**
 * Push de posts reais do blog WordPress (https://neraimob.com.br/blog)
 * via REST API: /blog/wp-json/wp/v2/posts?per_page=3&_embed
 * Substitui integralmente o antigo blog.html estático.
 *
 * @param int $limite Quantidade de posts
 * @return array<int, array{titulo:string, resumo:string, link:string, data:string, categoria:string, imagem:string, icone:string}>
 */
function nera_buscar_posts_wordpress(int $limite = 3): array
{
    $limite = max(1, min(6, $limite));
    $cacheFile = NERA_CACHE_DIR . '/wp_blog_posts_' . $limite . '.json';
    $ttl = 600;

    if (is_file($cacheFile) && (time() - filemtime($cacheFile)) < $ttl) {
        $cached = json_decode((string) @file_get_contents($cacheFile), true);
        if (is_array($cached) && !empty($cached)) {
            return $cached;
        }
    }

    $endpoint = rtrim(NERA_WP_API_URL, '?&') . '?per_page=' . $limite . '&_embed=1&status=publish';
    $raw = null;

    if (function_exists('curl_init')) {
        $ch = curl_init($endpoint);
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_FOLLOWLOCATION => true,
            CURLOPT_TIMEOUT => 5,
            CURLOPT_CONNECTTIMEOUT => 3,
            CURLOPT_HTTPHEADER => ['Accept: application/json', 'User-Agent: NeraImobWordPressPush/2.0'],
        ]);
        $resp = curl_exec($ch);
        $code = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);
        if ($code >= 200 && $code < 300 && is_string($resp)) {
            $raw = $resp;
        }
    } else {
        $ctx = stream_context_create(['http' => ['timeout' => 5, 'header' => "Accept: application/json\r\n"]]);
        $resp = @file_get_contents($endpoint, false, $ctx);
        if (is_string($resp)) {
            $raw = $resp;
        }
    }

    $icones = ['◉', '▥', '↗'];
    $posts = [];
    if (is_string($raw)) {
        $decoded = json_decode($raw, true);
        if (is_array($decoded)) {
            foreach ($decoded as $i => $item) {
                if (!is_array($item)) {
                    continue;
                }
                $titulo = trim(html_entity_decode(strip_tags((string) ($item['title']['rendered'] ?? '')), ENT_QUOTES | ENT_HTML5, 'UTF-8'));
                $resumoBruto = trim(html_entity_decode(strip_tags((string) ($item['excerpt']['rendered'] ?? '')), ENT_QUOTES | ENT_HTML5, 'UTF-8'));
                $resumo = trim((string) preg_replace('/\s+/', ' ', $resumoBruto));
                if (mb_strlen($resumo) > 125) {
                    $resumo = rtrim(mb_substr($resumo, 0, 122)) . '...';
                }
                $link = (string) ($item['link'] ?? 'https://neraimob.com.br/blog');
                $data = !empty($item['date']) ? date('d/m/Y', strtotime((string) $item['date'])) : '';
                $categoria = (string) ($item['_embedded']['wp:term'][0][0]['name'] ?? 'Blog nera imob');
                $imagem = (string) (
                    $item['_embedded']['wp:featuredmedia'][0]['media_details']['sizes']['medium_large']['source_url']
                    ?? $item['_embedded']['wp:featuredmedia'][0]['source_url']
                    ?? ''
                );

                if ($titulo !== '') {
                    $posts[] = [
                        'titulo' => $titulo,
                        'resumo' => $resumo,
                        'link' => $link,
                        'data' => $data,
                        'categoria' => $categoria,
                        'imagem' => $imagem,
                        'icone' => $icones[$i % count($icones)],
                    ];
                }
            }
        }
    }

    if (!empty($posts)) {
        @file_put_contents($cacheFile, json_encode($posts, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
        return $posts;
    }

    // Fallback editorial preservando a linha editorial do html-layout-novo apontando para neraimob.com.br/blog
    return [
        [
            'titulo' => 'Como manter a conversa com o cliente em movimento',
            'resumo' => 'Organização comercial e continuidade no relacionamento.',
            'link' => 'https://neraimob.com.br/blog/',
            'data' => '',
            'categoria' => 'Atendimento',
            'imagem' => '',
            'icone' => '◉',
        ],
        [
            'titulo' => 'Do contrato ao repasse: o que acompanhar',
            'resumo' => 'Rotina de locações com mais clareza.',
            'link' => 'https://neraimob.com.br/blog/',
            'data' => '',
            'categoria' => 'Gestão',
            'imagem' => '',
            'icone' => '▥',
        ],
        [
            'titulo' => 'O que observar ao escolher seu sistema',
            'resumo' => 'Integração, modularidade e crescimento por módulos.',
            'link' => 'https://neraimob.com.br/blog/',
            'data' => '',
            'categoria' => 'Tecnologia',
            'imagem' => '',
            'icone' => '↗',
        ],
    ];
}

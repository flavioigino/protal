<?php
declare(strict_types=1);

/**
 * Configuração do site institucional neraimob.com.br
 * - Login -> https://central.neraimob.com.br
 * - Contratação -> https://central.neraimob.com.br/contratar
 * - Preços -> Base de dados do Nera Central Laravel (via PDO MySQL ou API /api/publico/planos)
 * - Blog -> WordPress REST API https://neraimob.com.br/blog/wp-json/wp/v2/posts
 */

define('NERA_SITE_URL', rtrim(getenv('NERA_SITE_URL') ?: 'https://neraimob.com.br', '/'));
define('NERA_CENTRAL_URL', rtrim(getenv('NERA_CENTRAL_URL') ?: 'https://central.neraimob.com.br', '/'));
define('NERA_LOGIN_URL', NERA_CENTRAL_URL . '/');
define('NERA_CONTRATAR_URL', NERA_CENTRAL_URL . '/contratar');
define('NERA_PLANOS_API_URL', NERA_CENTRAL_URL . '/api/publico/planos');

// Opcional: conexão direta leitura MySQL na base do Nera Central Laravel (se hospedados no mesmo servidor)
define('NERA_CENTRAL_DB_HOST', getenv('NERA_CENTRAL_DB_HOST') ?: '');
define('NERA_CENTRAL_DB_PORT', getenv('NERA_CENTRAL_DB_PORT') ?: '3306');
define('NERA_CENTRAL_DB_NAME', getenv('NERA_CENTRAL_DB_NAME') ?: '');
define('NERA_CENTRAL_DB_USER', getenv('NERA_CENTRAL_DB_USER') ?: '');
define('NERA_CENTRAL_DB_PASS', getenv('NERA_CENTRAL_DB_PASS') ?: '');

// WordPress REST API oficial do blog neraimob.com.br/blog
define('NERA_WP_API_URL', getenv('NERA_WP_API_URL') ?: 'https://neraimob.com.br/blog/wp-json/wp/v2/posts');
define('NERA_CACHE_DIR', __DIR__ . '/../storage/cache');

if (!is_dir(NERA_CACHE_DIR)) {
    @mkdir(NERA_CACHE_DIR, 0775, true);
}

function nera_esc(?string $value): string
{
    return htmlspecialchars((string) $value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

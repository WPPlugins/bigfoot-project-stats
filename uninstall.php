<?php
defined( 'WP_UNINSTALL_PLUGIN' ) || exit;
require_once __DIR__ . '/src/Cache.php';
\Bigfoot\ProjectStats\Cache::cleanup( is_multisite(), true );

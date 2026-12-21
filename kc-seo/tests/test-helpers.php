<?php
// Proste testy czystych funkcji pomocniczych (bez WordPressa): php tests/test-helpers.php
define( 'ABSPATH', __DIR__ );
function add_action() {} function add_filter() {} function register_deactivation_hook() {} function apply_filters( $t, $v ) { return $v; }
function strip_shortcodes( $s ) { return preg_replace( '/\[[^\]]+\]/', '', $s ); }
function wp_strip_all_tags( $s ) { return trim( strip_tags( $s ) ); }
require __DIR__ . '/../kc-seo.php';
$fail = 0;
function ok( $c, $m ) { global $fail; echo ( $c ? 'OK   ' : 'FAIL ' ) . $m . "\n"; if ( ! $c ) { $fail++; } }
$t = KC_SEO::clean_text( '<style>.a{color:red}</style><p>Zbiornik <b>buforowy</b> &amp; wymiennik</p>[forminator_form id="1"]<script>alert(1)</script>' );
ok( 'Zbiornik buforowy & wymiennik' === $t, 'clean_text usuwa style, skrypty, shortcode i tagi: ' . $t );
ok( 'abc' === KC_SEO::trim_text( 'abc', 158 ), 'trim_text nie skraca krótkiego tekstu' );
$long = str_repeat( 'słowo ', 60 );
$r = KC_SEO::trim_text( $long, 158 );
ok( mb_strlen( $r ) <= 159 && '…' === mb_substr( $r, -1 ), 'trim_text skraca do ~158 znaków z wielokropkiem (' . mb_strlen( $r ) . ')' );
ok( false === strpos( $r, 'sło…' ) , 'trim_text tnie na granicy słowa' );
$c = KC_SEO::company();
ok( '+48605950731' === $c['phone'] && 1000 === $c['free_ship'], 'dane firmy' );
exit( $fail ? 1 : 0 );

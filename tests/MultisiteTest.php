<?php

declare(strict_types=1);

use CloakWP\VirtualFields\VirtualField;

require dirname(__DIR__) . '/vendor/autoload.php';

class WP_Post { public int $ID = 13; }
function add_action($name, $callback, ...$args) { if ($name === 'rest_api_init') $callback(); }
function add_filter(...$args) {}
function register_rest_field($types, $name, $args) { $GLOBALS['read'] = $args['get_callback']; }
function get_current_blog_id() { return $GLOBALS['site']; }
function get_current_user_id() { return $GLOBALS['viewer']; }

$site = $viewer = 1;
$calls = 0;
$field = VirtualField::make('site')->value(static function ($post) use (&$calls) {
  $calls++;
  return [get_current_blog_id(), get_current_user_id()];
});
register_virtual_fields('page', [$field]);
foreach ([[1, 1], [2, 1], [2, 2], [1, 1]] as [$site, $viewer]) {
  if ($site === 2 && $viewer === 1 && $field->getState() !== []) {
    throw new RuntimeException('Recursion state crossed sites.');
  }
  if ($read(new WP_Post()) !== [$site, $viewer]) {
    throw new RuntimeException('REST field crossed sites or viewers.');
  }
}
if ($calls !== 3) {
  throw new RuntimeException('Returning to the original site missed its cached value.');
}
echo "Multisite REST values and recursion state passed.\n";

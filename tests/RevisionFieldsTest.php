<?php

declare(strict_types=1);

use CloakWP\VirtualFields\VirtualField;

require dirname(__DIR__) . '/vendor/autoload.php';

class WP_Post {
  public int $ID = 42;
  public string $post_type = 'project';
  public string $post_content = 'published';
}
class WP_REST_Request {
  public function __construct(private mixed $fields, private string $method = 'GET') {}
  public function get_method(): string { return $this->method; }
  public function get_param($key): mixed { return $key === '_fields' ? $this->fields : null; }
}
class Response {
  public function __construct(public array $data = ['id' => 5]) {}
  public function get_data(): array { return $this->data; }
}
function add_action(...$args) {}
function add_filter($name, $callback, $priority, $accepted) {
  if ($name === 'rest_prepare_revision') {
    if ($accepted !== 3) throw new RuntimeException('Revision hook did not request the REST request.');
    $GLOBALS['revisionFilter'] = $callback;
  }
}
function get_post($id) { return $id === 42 ? new WP_Post() : null; }
function rest_ensure_response($data) { return new Response($data); }
function wp_parse_list($list) { return is_array($list) ? $list : preg_split('/[\s,]+/', $list, -1, PREG_SPLIT_NO_EMPTY); }
function rest_is_field_included($name, $fields) {
  foreach ($fields as $field) {
    if ($field === $name || str_starts_with($field, "$name.")) return true;
  }
  return false;
}

$calls = [];
$make = static function ($name) use (&$calls) {
  return VirtualField::make($name)->value(static function ($post) use ($name, &$calls) {
    $calls[] = $name;
    return $post->post_content;
  });
};
register_virtual_fields('project', [
  $make('acf'), $make('blocks_data'), $make('excluded')->excludeFrom(['rest_revisions']),
]);
$revision = (object) ['post_parent' => 42, 'post_content' => 'autosave'];
$both = ['acf', 'blocks_data'];
foreach ([
  [new WP_REST_Request(['id', 'content.raw', 'acf']), ['acf']],
  [new WP_REST_Request('id, acf.title'), ['acf']],
  [new WP_REST_Request('blocks_data'), ['blocks_data']],
  [new WP_REST_Request('id,excluded'), []],
  [new WP_REST_Request(''), $both],
  [new WP_REST_Request([]), $both],
  [new WP_REST_Request(null), $both],
  [new WP_REST_Request([['id']]), $both],
  [new WP_REST_Request('id', 'POST'), $both],
  [null, $both],
] as [$request, $expected]) {
  $calls = [];
  $response = $revisionFilter(new Response(), $revision, $request);
  if ($calls !== $expected || $response->data !== ['id' => 5] + array_fill_keys($expected, 'autosave')) {
    throw new RuntimeException('Incorrect callback set or revision content.');
  }
}
$response = new Response();
$revision->post_parent = 0;
if ($revisionFilter($response, $revision) !== $response) throw new RuntimeException('Missing parent changed the response.');
echo "Revision field selection and autosave contents passed.\n";

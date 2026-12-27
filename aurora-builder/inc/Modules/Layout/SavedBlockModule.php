<?php
namespace Litheme\Modules\Layout;

use Litheme\Core\{AbstractModule,Renderer};
use Litheme\Support\{Html,Icons,Media,Color};

final class SavedBlockModule extends AbstractModule {
	protected const ID = 'saved-block';
	protected const LABEL = '引用已保存模块';
	protected const ICON = 'bookmark';

	// References are immutable library entries. Scope child IDs to each occurrence.
	public function resolve(array $s,string $id): ?array {
		$ws_id = class_exists(\Litheme\Saas\Context::class) ? \Litheme\Saas\Context::workspace_id() : 0;
		$block = \Litheme\Core\SavedBlocks::get((int)($s['blockId'] ?? 0), $ws_id);
		if (!$block) return null;
		$index = 0;
		$scope = static function(array $entry) use (&$scope,&$index,$id): ?array {
			$type = isset($entry['type']) && is_scalar($entry['type']) ? (string)$entry['type'] : '';
			if ($type === '' || $type === 'saved-block') return null;
			$module = \Litheme\Core\ModuleRegistry::get($type);
			if (!$module) return null;
			$settings = isset($entry['settings']) && is_array($entry['settings']) ? $entry['settings'] : [];
			$settings['anchor'] = '';
			$slots = [];
			foreach ($module->container_slots($settings) as $name=>$slot) {
				$children = isset($slot['children']) && is_array($slot['children']) ? $slot['children'] : [];
				$scoped = [];
				foreach ($children as $child) {
					if (!is_array($child)) continue;
					$res = $scope($child);
					if ($res !== null) $scoped[] = $res;
				}
				$slots[$name] = $scoped;
			}
			if ($slots) $settings = $module->with_container_slots($settings,$slots);
			return ['id'=>$id.'-ref-'.(++$index),'type'=>$type,'settings'=>$settings];
		};
		return $scope($block);
	}

	protected function content(): array {
		return ['blockId'=>self::field('选择源模块','saved','')];
	}

	public function render(array $s, array $c, Renderer $r): string {
		$node = $this->resolve($s,$c['id']);
		if (!$node) return $c['preview'] ? '<p class="lt-reference-empty">请选择可用的源模块</p>' : '';
		return Renderer::render_node($node,$c['depth']+1,$c['id'],false);
	}
}

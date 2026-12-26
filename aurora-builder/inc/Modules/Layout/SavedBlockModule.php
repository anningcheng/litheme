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
		$block = \Litheme\Core\SavedBlocks::get((int)$s['blockId']);
		if (!$block) return null;
		$index = 0;
		$scope = static function(array $entry) use (&$scope,&$index,$id): array {
			if ($entry['type']==='saved-block') throw new \InvalidArgumentException('源模块不能包含引用');
			$settings = $entry['settings'];
			$settings['anchor'] = '';
			$module = \Litheme\Core\ModuleRegistry::get($entry['type']);
			$slots = [];
			foreach ($module->container_slots($settings) as $name=>$slot) $slots[$name] = array_map($scope,$slot['children']);
			if ($slots) $settings = $module->with_container_slots($settings,$slots);
			return ['id'=>$id.'-ref-'.(++$index),'type'=>$entry['type'],'settings'=>$settings];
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

<?php
namespace Litheme\Core;

use Litheme\Support\Color;

abstract class AbstractModule implements ModuleInterface {
	protected const SLOT = '';
	protected const JS = [];
	protected const LINK = ['url'=>'','newTab'=>false,'nofollow'=>false];
	protected const MEDIA = ['id'=>0,'url'=>''];
	protected const SPACE = ['unit'=>'px','linked'=>true,'top'=>0,'right'=>0,'bottom'=>0,'left'=>0];
	private ?array $tabs = null;

	public function id(): string { return static::ID; }
	public function label(): string { return static::LABEL; }
	public function icon(): string { return static::ICON; }

	abstract protected function content(): array;
	protected function style(): array { return []; }

	protected static function field(string $label,string $type='text',mixed $default='',array $extra=[]): array {
		return compact('label','type','default')+$extra;
	}

	protected static function choice(string $label,array $options,string $default,string $type='radio'): array {
		return self::field($label,$type,$default,compact('options'));
	}

	protected static function number(string $label,mixed $default,int|float $min,int|float $max,string $unit='',float $step=1,string $type='number'): array {
		$responsive = is_array($default);
		return self::field($label,$type,$default,compact('min','max','step','unit','responsive'));
	}

	protected static function repeat(string $label,array $itemFields,array $rows,int $min=0): array {
		foreach ($itemFields as $key=>&$f) $f['name'] = $key;
		$default = array_map(fn($row)=>$row+Schema::defaults($itemFields),$rows);
		return self::field($label,'repeat',$default,compact('itemFields','min'));
	}

	protected static function devices(mixed $pc,mixed $tablet,mixed $mobile): array { return compact('pc','tablet','mobile'); }
	protected static function heading(): array {
		return ['title'=>self::field('区块标题'),'subtitle'=>self::field('副标题'),'more'=>self::field('更多链接','link',self::LINK)];
	}
	protected static function columns(): array {
		return ['columns'=>self::field('每行列数','radio',self::devices('3','2','1'),['responsive'=>true,'options'=>[1=>'1',2=>'2',3=>'3',4=>'4',5=>'5',6=>'6']]),
			'gap'=>self::number('间距',self::devices(24,18,14),0,100,'px',1,'range')];
	}
	protected static function align(): array {
		return ['align'=>self::field('对齐方式','radio',self::devices('left','left','left'),['responsive'=>true,'options'=>['left'=>'靠左','center'=>'居中','right'=>'靠右']])];
	}
	protected static function surface(): array {
		return [
			'background'=>self::field('背景','color','',['gradient'=>true,'section'=>'背景与遮罩']),
			'border'=>self::field('边框','border',['style'=>'none','width'=>1,'color'=>'#e3eaf3'],['section'=>'边框与阴影']),
			'radius'=>self::number('圆角',0,0,100,'px',1,'range')+['section'=>'边框与阴影'],
			'shadow'=>self::field('阴影','shadow',['preset'=>'none','x'=>0,'y'=>8,'blur'=>24,'color'=>'#12284926'],['section'=>'边框与阴影']),
		];
	}
	protected function advanced_fields(): array {
		return [
			'anchor'=>self::field('锚点 ID','anchor'),
			'animate'=>self::choice('入场动效',['none'=>'无','fade'=>'淡入','rise'=>'上移','zoom'=>'缩放'],'none'),
			'hideOn'=>self::field('在以下设备隐藏','visibility',self::devices(false,false,false)),
			'customClass'=>self::field('自定义 CSS 类','classes'),
			'zIndex'=>self::number('堆叠顺序',0,-100,999),
		];
	}

	private function tabs(): array {
		if ($this->tabs) return $this->tabs;
		$space = [];
		foreach (['margin'=>'外边距','padding'=>'内边距'] as $key=>$label) {
			$space[$key] = self::field($label,'spacing',self::SPACE,['section'=>'内外边距','responsive'=>true]);
		}
		$tabs = [];
		foreach (['内容'=>$this->content(),'样式'=>$this->style()+$space,'高级'=>$this->advanced_fields()] as $name=>$fields) {
			foreach ($fields as $key=>&$field) {
				$field['name'] = $key;
				$field['default'] = Schema::default_for_field($field);
				$field['section'] ??= match ($name) { '内容'=>'内容设置','样式'=>'布局与排版',default=>'显示与定位' };
			}
			unset($field);
			$tabs[] = compact('name','fields');
		}
		return $this->tabs = $tabs;
	}

	public function fields(): array { return array_merge(...array_column($this->tabs(),'fields')); }

	public function to_array(): array {
		$group = explode('\\',static::class)[2];
		$fields = $this->fields();
		$defaults = Schema::defaults($fields);
		return ['id'=>$this->id(),'label'=>$this->label(),'group'=>strtolower($group),
			'groupLabel'=>['Layout'=>'布局容器','Basic'=>'排版与媒体','Marketing'=>'品牌营销','Dynamic'=>'互动与内容'][$group],
			'icon'=>$this->icon(),'description'=>static::LABEL,'isContainer'=>static::SLOT !== '',
			'tabs'=>$this->tabs(),'fields'=>$fields,'defaults'=>$this->prepare_container_settings($defaults,[])];
	}

	public function prepare_container_settings(array $s,array $raw): array {
		$key = static::SLOT;
		if (!$key) return $s;
		$rows = $raw[$key] ?? [];
		if (!is_array($rows)) throw new \InvalidArgumentException('子模块列表无效');
		if ($key === 'modules') return $s+[$key=>$rows];
		$count = count($s[$key === 'grids' ? 'columns' : 'items']);
		$s[$key] = array_fill(0,$count,[]);
		foreach (array_values($rows) as $i=>$row) {
			if (!is_array($row)) throw new \InvalidArgumentException('分栏数据无效');
			array_push($s[$key][min($i,$count-1)],...array_values($row));
		}
		return $s;
	}

	public function container_slots(array $s): array {
		$key = static::SLOT;
		if (!$key) return [];
		if ($key === 'modules') return ['modules'=>['children'=>$s[$key]]];
		$out = [];
		foreach ($s[$key] as $i=>$items) $out[($key==='grids'?'grid:':'tabs:').$i] = ['children'=>$items];
		return $out;
	}
	public function with_container_slots(array $s,array $slots): array {
		$s[static::SLOT] = $slots['modules'] ?? array_values($slots);
		return $s;
	}

	public function assets(array $s): array {
		$icons = [];
		$own = array_diff_key($s,array_flip(['modules','grids','tabs']));
		array_walk_recursive($own,static function($value,$key) use (&$icons) {
			if ($key === 'icon' && $value) $icons[] = $value;
		});
		return ['css'=>[$this->id()],'js'=>static::JS,'icons'=>$icons];
	}

	public function style_css(array $s,string $id): string {
		$base = '';
		if (isset($s['background'])) $base .= 'background:'.(Color::css_background($s['background']) ?: 'transparent').';';
		if (!empty($s['zIndex'])) $base .= 'z-index:'.$s['zIndex'].';';
		if (isset($s['radius'])) $base .= 'border-radius:'.$s['radius'].'px;';
		if (isset($s['border'])) {
			$b = $s['border'];
			$base .= "border:{$b['width']}px {$b['style']} {$b['color']};";
		}
		if (isset($s['shadow'])) {
			$h = $s['shadow'];
			$base .= 'box-shadow:'.match ($h['preset']) {
				'soft'=>'var(--lt-shadow)','lift'=>'0 18px 46px #102e5833','glow'=>'0 6px 30px color-mix(in srgb,var(--lt-primary) 28%,transparent)',
				'custom'=>"{$h['x']}px {$h['y']}px {$h['blur']}px {$h['color']}",default=>'none'
			}.';';
		}
		$css = '';
		$last = [];
		foreach (['pc'=>0,'tablet'=>1024,'mobile'=>700] as $device=>$width) {
			$rules = $width ? '' : $base;
			foreach (['padding','margin'] as $key) {
				$v = $s[$key][$device];
				$sides = [];
				foreach (['top','right','bottom','left'] as $dir) $sides[] = $v[$dir].$v['unit'];
				$value = implode(' ',$sides);
				if (($last[$key] ?? '') !== $value) $rules .= "$key:$value;";
				$last[$key] = $value;
			}
			foreach (['columns'=>'','gap'=>'px','align'=>'','fontSize'=>'px','lineHeight'=>'','letterSpacing'=>'px','minHeight'=>'px'] as $key=>$unit) {
				if (!isset($s[$key][$device])) continue;
				$value = $s[$key][$device].$unit;
				if (($last[$key] ?? '') !== $value) $rules .= '--lt-'.$key.':'.$value.';';
				$last[$key] = $value;
			}
			if (!$rules) continue;
			$rule = '#lt-node-'.$id.'{'.$rules.'}';
			$css .= $width ? "@media(max-width:{$width}px){".$rule.'}' : $rule;
		}
		return $css;
	}
}

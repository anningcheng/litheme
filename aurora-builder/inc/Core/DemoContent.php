<?php
namespace Litheme\Core;

final class DemoContent {
	public static function tree(int $pageId,int $imageId=0): array {
		$node = static fn(string $id,string $type,array $settings=[])=>compact('id','type','settings');
		$space = static fn(int $top,int $bottom)=>['top'=>$top,'bottom'=>$bottom,'left'=>0,'right'=>0,'unit'=>'px','linked'=>false];
		$pad = ['pc'=>$space(76,76),'tablet'=>$space(56,56),'mobile'=>$space(40,40)];
		$center = ['pc'=>'center','tablet'=>'center','mobile'=>'center'];
		$url = $imageId ? wp_get_attachment_url($imageId) : LITHEME_URI.'assets/images/showcase-dashboard.png';
		return [
			$node('intro','section',[
				'anchor'=>'intro','scene'=>'mountain','overlayHeader'=>'1',
				'minHeight'=>['pc'=>610,'tablet'=>520,'mobile'=>460],
				'modules'=>[
					$node('headline','heading',[
						'title'=>'在画布上搭建 WordPress 网站','tag'=>'h1','align'=>$center,'weight'=>700,
						'fontSize'=>['pc'=>54,'tablet'=>40,'mobile'=>32],
						'subtitle'=>'用 Litheme 拖放模块、调整布局，随时预览电脑和手机上的效果。',
					]),
					$node('actions','button-group',['align'=>$center,'margin'=>$space(32,0),'items'=>[
						['title'=>'查看工作台','link'=>['url'=>'#workspace'],'variant'=>'outline'],
						['title'=>'了解功能','link'=>['url'=>'#features'],'icon'=>'arrow-down']
					]])
				]
			]),
			$node('notices','alert',['mode'=>'notice','label'=>'使用提示','items'=>[
				['title'=>'打开页面搭建器，按 Ctrl + K 快速查找和插入模块。','link'=>['url'=>'#faq']],
				['title'=>'切换到手机预览，可以单独设置小屏幕的字号和间距。','link'=>['url'=>'#workspace']]
			]]),
			$node('chapters','anchor-nav',['layout'=>'dots','items'=>[
				['title'=>'首页','anchor'=>'intro'],['title'=>'功能','anchor'=>'features'],['title'=>'工作台','anchor'=>'workspace'],
				['title'=>'方案','anchor'=>'plans'],['title'=>'常见问题','anchor'=>'faq']
			]]),
			$node('tools','section',['padding'=>$pad,'anchor'=>'features','modules'=>[
				$node('benefits','feature-grid',[
					'title'=>'从第一屏到整站','align'=>$center,'columns'=>['pc'=>'3','tablet'=>'3','mobile'=>'1'],'items'=>[
						['icon'=>'panels-top-left','title'=>'在画布中排版','text'=>'拖动分栏、标题和图片，直接查看页面效果。'],
						['icon'=>'smartphone','title'=>'按设备微调','text'=>'切换桌面、平板和手机，分别调整字号与留白。'],
						['icon'=>'layers','title'=>'跨页面复用','text'=>'把常用区块保存到模块库，随时插入其他页面。']
					]
				])
			]]),
			$node('workspace','section',['anchor'=>'workspace','background'=>'#f6f9fe','scene'=>'blueprint','padding'=>$pad,'modules'=>[
				$node('screens','tab-showcase',['items'=>[
					['title'=>'页面搭建','text'=>'在画布中选中模块，直接修改内容、配色与间距。','image'=>['id'=>$imageId,'url'=>$url]],
					['title'=>'主题设置','text'=>'统一网站的品牌色、导航样式和页面宽度。','image'=>['url'=>LITHEME_URI.'assets/images/showcase-settings.png']]
				]]),
				$node('facts','stats-counter',['margin'=>$space(36,0),'columns'=>['pc'=>'3','tablet'=>'3','mobile'=>'3'],'items'=>[
					['title'=>'原生模块','value'=>ModuleRegistry::count()],['title'=>'区块模板','value'=>13],['title'=>'预览设备','value'=>3]
				]])
			]]),
			$node('plans','section',['anchor'=>'plans','padding'=>$pad,'modules'=>[
				$node('prices','pricing',['title'=>'价格方案示例','align'=>$center,'items'=>[
					['title'=>'基础版','price'=>39,'annual'=>390,'button'=>'了解功能','link'=>['url'=>'#features'],
						'benefits'=>[['text'=>'可视化编辑'],['text'=>'多设备预览']]],
					['title'=>'专业版','price'=>99,'annual'=>990,'badge'=>'推荐','button'=>'查看工作台','link'=>['url'=>'#workspace'],
						'benefits'=>[['text'=>'基础版全部功能'],['text'=>'跨页面模块库']]],
					['title'=>'企业版','price'=>199,'annual'=>1990,'button'=>'查看常见问题','link'=>['url'=>'#faq'],
						'benefits'=>[['text'=>'专业版全部功能'],['text'=>'专属顾问']]]
				]])
			]]),
			$node('answers','section',['anchor'=>'faq','width'=>'custom','maxWidth'=>840,'background'=>'#f6f9fe','padding'=>$pad,'modules'=>[
				$node('questions','accordion',['title'=>'常见问题','items'=>[
					['title'=>'如何开始编辑？','text'=>'登录后台，打开“页面 → 页面搭建”，选择要编辑的页面。'],
					['title'=>'可以只调整手机上的字号吗？','text'=>'可以。切换到手机视图，再在标题的样式面板里调整字号。'],
					['title'=>'如何找到已经添加的模块？','text'=>'按 Ctrl + K 搜索标题，或从顶部大纲中选中它。'],
					['title'=>'可以恢复之前的页面吗？','text'=>'从发布历史中选择一个版本，预览确认后再发布。']
				]])
			]])
		];
	}
}

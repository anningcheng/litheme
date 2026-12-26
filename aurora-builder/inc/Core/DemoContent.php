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
				'background'=>['mode'=>'gradient','from'=>'#f5faff','to'=>'#e5f0ff','angle'=>118],
				'padding'=>$pad,
				'modules'=>[$node('workspace','grid',[
					'columns'=>[10,14],'vertical'=>'center','tabletColumns'=>'1','gap'=>['pc'=>52,'tablet'=>34,'mobile'=>28],
					'grids'=>[[
						$node('headline','heading',[
							'title'=>"在页面上编辑，\n随时预览每一屏。",'tag'=>'h1','weight'=>700,
							'fontSize'=>['pc'=>48,'tablet'=>42,'mobile'=>34],'textColor'=>'#102d53',
							'subtitle'=>'用 Litheme 搭建 WordPress 网站。拖入模块，调整布局，再切换到手机视图检查每个细节。',
						]),
						$node('actions','button-group',['margin'=>$space(28,0),'items'=>[
							['title'=>'查看功能','link'=>['url'=>'#features'],'icon'=>'arrow-down'],
							['title'=>'常见问题','link'=>['url'=>'#faq'],'variant'=>'outline']
						]])
					],[
						$node('screen','image',[
							'image'=>['id'=>$imageId,'url'=>$url],'alt'=>'Litheme 页面搭建工作台','radius'=>14,
							'ratio'=>'16:10','shadow'=>['preset'=>'lift'],'lightbox'=>'1'
						])
					]]
				])]
			]),
			$node('tools','section',['padding'=>$pad,'anchor'=>'features','modules'=>[
				$node('benefits','feature-grid',[
					'title'=>'从第一屏到整站','align'=>$center,'items'=>[
						['icon'=>'panels-top-left','title'=>'在画布中排版','text'=>'拖动分栏、标题和图片，直接查看页面效果。'],
						['icon'=>'smartphone','title'=>'按设备微调','text'=>'切换桌面、平板和手机，分别调整字号与留白。'],
						['icon'=>'layers','title'=>'跨页面复用','text'=>'把常用区块保存到模块库，随时插入其他页面。']
					]
				])
			]]),
			$node('numbers','section',['modules'=>[$node('facts','stats-counter',['items'=>[
				['title'=>'原生模块','value'=>37],['title'=>'区块模板','value'=>11],['title'=>'预览设备','value'=>3]
			]])]]),
			$node('plans','section',['padding'=>$pad,'modules'=>[$node('prices','pricing',['title'=>'价格方案示例','align'=>$center])]]),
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

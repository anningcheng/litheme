import type { ModuleNode, SectionPreset } from '@/types'

export interface RichSectionPreset extends SectionPreset {
  preview: 'hero-light' | 'hero-blue' | 'features-4' | 'process-4' | 'stats-4' | 'pricing-3' | 'reviews-3' | 'faq' | 'cta-blue' | 'hero-dark' | 'split' | 'articles' | 'products'
}

const center = {pc:'center',tablet:'center',mobile:'center'}
const four = {pc:'4',tablet:'2',mobile:'1'}
const space = (top:number,bottom=top)=>({top,right:0,bottom,left:0,unit:'px',linked:false})
const node = (type:string,settings:ModuleNode['settings']):ModuleNode=>({id:type,type,settings})
function section(modules:ModuleNode[],background='#ffffff') {
  return [node('section',{modules,background,padding:{pc:space(72),tablet:space(52),mobile:space(36)}})]
}
function intro(title:string,blue=false) {
  return section([
    node('heading',{title,align:center,tag:'h2',textColor:blue?'#ffffff':'#103263',fontSize:{pc:46,tablet:36,mobile:28}}),
    node('button-group',{align:center,margin:{pc:space(24,0),tablet:space(20,0),mobile:space(16,0)},items:[
      {title:'了解详情',link:{url:'#features',newTab:false,nofollow:false},background:blue?'#ffffff':'#197dff',textColor:blue?'#1255b3':'#ffffff',variant:'fill'},
      {title:'联系我们',link:{url:'#contact',newTab:false,nofollow:false},textColor:blue?'#ffffff':'#1255b3',variant:'outline'}
    ]})
  ],blue?'#123c7e':'#edf5ff')
}

export const SECTION_PRESETS: RichSectionPreset[] = [
  {id:'light',name:'浅蓝首屏',category:'hero',description:'居中标题与双按钮',icon:'sun',preview:'hero-light',nodes:intro('把品牌故事讲给更多人听')},
  {id:'blue',name:'深蓝首屏',category:'hero',description:'深蓝背景与高对比按钮',icon:'moon',preview:'hero-blue',nodes:intro('为团队搭建专属网站',true)},
  {id:'immersive',name:'沉浸首屏',category:'hero',description:'深色大图，与透明页眉融为一体',icon:'mountain',preview:'hero-dark',
    nodes:[node('section',{scene:'mountain',overlayHeader:'1',minHeight:{pc:680,tablet:560,mobile:500},padding:{pc:space(72),tablet:space(52),mobile:space(36)},
      background:{mode:'gradient',color:'#081a33',from:'#071325',to:'#0f3a6b',angle:150},modules:[
        node('heading',{title:'让每一次访问都值得停留',subtitle:'用一句话说明你能为客户解决什么问题',subtitleColor:'#c3d6ef',align:center,tag:'h1',textColor:'#ffffff',weight:700,fontSize:{pc:58,tablet:44,mobile:32}}),
        node('button-group',{align:center,margin:{pc:space(32,0),tablet:space(26,0),mobile:space(20,0)},items:[
          {title:'立即开始',link:{url:'#contact',newTab:false,nofollow:false},variant:'fill'},
          {title:'查看案例',link:{url:'#features',newTab:false,nofollow:false},textColor:'#ffffff',variant:'outline'}]})
      ]})]},
  {id:'articles',name:'分类资讯',category:'feature',description:'文章分类切换、总数与分页',icon:'newspaper',preview:'articles',
    nodes:section([node('post-collection',{title:'最新资讯',categoryFilter:'1',layout:'cards',number:6,pagination:'1'})])},
  {id:'products',name:'分类产品',category:'feature',description:'独立产品库，四列分类网格',icon:'package',preview:'products',
    nodes:section([node('product-showcase',{title:'最新产品',source:'product',productOrder:'date',categoryFilter:'1',number:8,pagination:'1',
      columns:{...four,mobile:'2'},gap:{pc:18,tablet:16,mobile:12}})],'#f6f9fe')},
  {id:'about',name:'图文介绍',category:'feature',description:'左图右文，附要点清单',icon:'columns-2',preview:'split',
    nodes:section([node('grid',{columns:[12,12],vertical:'center',tabletColumns:'1',gap:{pc:56,tablet:32,mobile:24},grids:[
      [node('image',{ratio:'4:3',radius:14})],
      [node('heading',{title:'关于我们',subtitle:'介绍团队、经验和做事方式',tag:'h2'}),
       node('checklist',{margin:{pc:space(20,0),tablet:space(20,0),mobile:space(16,0)},items:['十年行业经验','专人全程跟进','交付后持续维护'].map(text=>({text,checked:true}))}),
       node('button-group',{margin:{pc:space(26,0),tablet:space(22,0),mobile:space(18,0)},items:[{title:'了解更多',link:{url:'#contact',newTab:false,nofollow:false},variant:'outline'}]})]
    ]})],'#f7faff')},
  {id:'benefits',name:'四项优势',category:'feature',description:'圆形图标与简短说明',icon:'layout-grid',preview:'features-4',
    nodes:section([node('feature-grid',{title:'我们的服务',anchor:'features',align:center,columns:four,
      items:['品牌设计','内容策划','网站开发','运营支持'].map((title,i)=>({title,icon:['palette','pencil','code','headset'][i]}))})])},
  {id:'process',name:'服务流程',category:'feature',description:'横向四步流程',icon:'workflow',preview:'process-4',
    nodes:section([node('process-steps',{title:'合作流程',align:center,columns:four,items:['沟通','策划','实施','交付'].map(title=>({title}))})])},
  {id:'numbers',name:'关键指标',category:'feature',description:'四列数字与单位',icon:'chart-column',preview:'stats-4',
    nodes:section([node('stats-counter',{columns:four,items:['服务客户','满意度','项目交付','服务时长'].map((title,i)=>({title,value:[54,99,60,24][i],suffix:['+','%','','h'][i]}))})])},
  {id:'plans',name:'价格对比',category:'marketing',description:'三档方案与月付年付切换',icon:'tag',preview:'pricing-3',nodes:section([node('pricing',{title:'选择适合你的方案',align:center})])},
  {id:'voices',name:'客户评价',category:'marketing',description:'三列五星评价',icon:'quote',preview:'reviews-3',
    nodes:section([node('testimonials',{title:'客户反馈',align:center,items:['林女士','陈先生','刘女士'].map((name,i)=>({name,text:['操作简单，上手很快。','交付后也能自己修改。','手机上浏览很方便。'][i]}))})])},
  {id:'questions',name:'常见问题',category:'feature',description:'折叠问答列表',icon:'circle-help',preview:'faq',
    nodes:section([node('accordion',{title:'常见问题',items:[{title:'如何开始合作？',text:'通过下方联系方式告诉我们你的需求。'},{title:'交付后可以自己维护吗？',text:'可以在后台自行更新内容。'}]})])},
  {id:'contact',name:'联系横幅',category:'marketing',description:'引导访客咨询',icon:'mail',preview:'cta-blue',
    nodes:section([node('heading',{title:'和我们聊聊你的项目',textColor:'#ffffff',anchor:'contact',align:center}),
      node('button-group',{align:center,items:[{title:'发送邮件',link:{url:'mailto:hello@example.com',newTab:false,nofollow:false}}]})],'#123c7e')}
]

# Litheme 3.0

适用于 WordPress 6.4 及以上、PHP 8.1 及以上。将工作台 dist 中的 litheme-3.0.2.zip 上传到「外观 → 主题」，或将整个 aurora-builder 目录放到 wp-content/themes。保留目录名以便现有站点继续使用原主题路径。

## 开始使用

- 全新启用且没有静态首页时，安装程序创建演示页面。已有首页不会被替换。新建页面可选择「可视化页面搭建」模板，再从「页面 → 页面搭建」打开。
- 在模块库点击或拖动添加模块。支持 37 个模块和 9 套组合区块。Ctrl + K 可插入模块、定位节点、切换预览或发布。Ctrl + Z 撤销，Ctrl + S 发布。
- 「内容」编辑文字、图片和数据来源。「样式」调整布局、色彩和间距。点设备角标或顶栏切换三端，平板从 1024px 开始，手机从 700px 开始。「高级」设置锚点、动效、分端隐藏与层级。
- 未发布修改每 5 秒暂存到当前标签页的 sessionStorage。刷新可以恢复，关闭标签页后浏览器可能清除。发布保留最近 10 次快照。恢复快照先在画布预览，发布后生效。
- 模块库中的条目是快照。直接插入会得到独立副本。「引用已保存模块」按来源渲染，删除来源会影响引用它的页面。引用不允许嵌套。
- 「外观 → 菜单」可选六种下拉布局。主题设置有九个分组。产品模块读取普通文章分类和文章自定义字段 price，缺少价格时显示咨询标签。地图需提供可嵌入的服务商页面或静态地图。视频支持本地媒体、HLS 播放地址和受支持平台的标准视频页链接。

## 升级与数据

3.0 使用新的数据结构，不自动转换旧页面、历史、菜单配置或模块库。先备份站点和数据库。要在空白搭建页生成示例，从工作台目录运行 `wp --path=/path/to/wordpress eval-file scripts/seed-demo.php 页面ID`。它只为没有新版页面树、历史和缓存的指定页面写入示例，不切换首页。自定义页面需按新字段结构重新搭建。回退时恢复原主题文件及对应数据库备份。

## 在线更新

3.0.1 起，主题从 [GitHub Releases](https://github.com/anningcheng/litheme/releases) 检查新版本，有更新时可在「仪表盘 → 更新」或「外观 → 主题」一键更新。3.0.0 没有更新检查，需手动上传一次最新安装包。服务器需能访问 github.com。主题目录名不是 aurora-builder，或目录是指向源码的链接时，不提示更新。更新会替换整个主题目录，请勿把自己的改动直接写在主题文件里。

## 开发

在相邻的 aurora-studio 目录运行 `npm ci`、`npm run build`、`npm run pack`。打包需要 Python 3。安装包不包含工作台源码或 node_modules。REST 根为 litheme/v1，后台使用 WordPress 登录会话、REST nonce 与对应对象权限。页面树保存在 _lt_modules，统一保存入口预编译 _lt_compiled_css 和 _lt_used_assets。修改样式或缓存结构应更新主题版本。

发布新版本：修改 style.css、functions.php 和 package.json 的版本号，运行 `npm run pack`，创建标签为 v版本号 的 GitHub Release，同时上传 dist 中的 litheme-版本号.zip 和 update.json。缺少任一文件，站点都无法更新。

新增模块时，在 inc/Modules 对应分组实现 Core/AbstractModule，注册到 Core/ModuleRegistry，创建同名的 assets/css/modules 样式，按需声明脚本。图标清单在 inc/Support/icons.json。图标来自 Lucide，轮播使用 Swiper 11，HLS 播放使用 hls.js，编辑器内拖拽使用 Sortable。许可证见 assets/vendor。

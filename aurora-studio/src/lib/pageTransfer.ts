import type { ModuleDefinition, ModuleNode } from '@/types'
import { childSlotArrays, cleanForApi, collectIds, newModuleId } from './tree'

export type ImportMode = 'append' | 'replace'

export function exportContent(nodes:ModuleNode[], title:string) {
  return JSON.stringify({
    format: 'litheme',
    version: '3.0',
    site: window.LithemeStudio!.siteUrl,
    title, exportedAt: new Date().toISOString(),
    modules: cleanForApi(nodes),
  }, null, 2)
}

function record(value:unknown): value is Record<string,unknown> {
  return !!value && typeof value==='object' && !Array.isArray(value)
}

export function parseContent(raw:string, schema:ModuleDefinition[], current:ModuleNode[], mode:ImportMode) {
  let data:unknown
  try { data=JSON.parse(raw.trim()) }
  catch (err) {
    const pos = /position (\d+)/.exec((err as Error).message)
    const line = pos ? raw.trim().slice(0,Number(pos[1])).split('\n').length : null
    throw new Error(line ? '第 '+line+' 行附近的 JSON 格式不正确，请检查引号、括号和逗号。' : '无法解析 JSON，请检查内容是否完整。')
  }
  const page = record(data) && 'modules' in data ? data : null
  if (page?.format && page.format!=='litheme') throw new Error('请选择 Litheme 导出的页面文件。')
  if (page?.version && String(page.version).split('.')[0]!=='3') throw new Error('页面版本不支持，请使用 Litheme 3.x 导出的文件。')
  const nodes = page ? page.modules : Array.isArray(data) ? data : [data]
  if (!Array.isArray(nodes) || !nodes.length) throw new Error('未找到可导入的模块。')
  const crossSite = !!page?.site && page.site !== window.LithemeStudio!.siteUrl
  const defs = new Map(schema.map(d=>[d.id,d]))
  const ids = mode==='append' ? collectIds(current) : new Set<string>()
  const anchors = new Set<string>()
  const renamed = new Map<string,string>()
  const names = new Set<string>()
  const warnings = new Set<string>()
  let count=0

  function existing(list:ModuleNode[]) {
    for(const n of list){
      if (n.settings.anchor) anchors.add(n.settings.anchor)
      childSlotArrays(n).forEach(existing)
    }
  }
  if (mode==='append') existing(current)
  function readList(list: unknown, path:string, depth:number): ModuleNode[] {
    if(!Array.isArray(list)) throw new Error(path+' 应为模块列表。')
    if(depth>12 && list.length) throw new Error('模块嵌套不能超过 12 层。')
    return list.map((rawNode,i)=>{
      const where=path+' / 第 '+(i+1)+' 项'
      if(!record(rawNode) || typeof rawNode.type!=='string') throw new Error(where+' 缺少模块类型。')
      const type=rawNode.type
      const def=defs.get(type)
      if(!def) throw new Error(where+' 包含未知模块「'+type+'」，请检查来源版本。')
      if(++count>400) throw new Error('一次最多导入 400 个模块。')
      names.add(def.label)
      const source=rawNode.settings ?? {}
      if(!record(source)) throw new Error(where+' 的设置格式有误。')
      const settings:ModuleNode['settings'] = {}
      const slot=type==='grid'?'grids':type==='tabs'?'tabs':def.isContainer?'modules':''
      for(const [key,value] of Object.entries(source)){
        if(key===slot && key){
          if(key==='modules') settings.modules=readList(value,where,depth+1)
          else {
            if(!Array.isArray(value)) throw new Error(where+' 的分栏格式有误。')
            settings[key]=value.map((row,n)=>readList(row,where+' / 分组 '+(n+1),depth+1))
          }
          continue
        }
        if(key.startsWith('__')) continue
        if (!Object.hasOwnProperty.call(def.fields,key)) throw new Error(where+' 的「'+def.label+'」不支持字段 '+key+'。')
        const field=def.fields[key]!
        if (['repeat','list-lines','columns','select-multi'].includes(field.type) && !Array.isArray(value)) {
          throw new Error(where+' 的「'+field.label+'」应为列表。')
        }
        if(field.type==='repeat' && Array.isArray(value) && !value.every(record)) throw new Error(where+' 的「'+field.label+'」包含无效条目。')
        if(key==='anchor' && typeof value==='string' && value) {
          let name=value
          let next=2
          while(anchors.has(name)) name=value+'-'+next++
          if(name!==value) renamed.set(value,name)
          anchors.add(name)
          settings.anchor=name
        } else settings[key]=value
      }
      if(type==='saved-block' && settings.blockId) {
        if(crossSite) throw new Error('文件含其他站点的已保存模块引用。请先在来源页将引用改为独立副本。')
        warnings.add('引用的已保存模块需要在本站模块库中存在。')
      }
      const id = typeof rawNode.id==='string' && /^[A-Za-z0-9_-]{1,80}$/.test(rawNode.id) && !ids.has(rawNode.id)
        ? rawNode.id : newModuleId(ids)
      ids.add(id)
      return {id,type,settings}
    })
  }

  const modules = readList(nodes,'页面',0)
  if (ids.size>400) throw new Error('追加后页面将超过 400 个模块，请减少内容或选择替换。')
  if (renamed.size) warnings.add('将重命名 '+renamed.size+' 个重复锚点并更新导入内容中的链接。')
  if (crossSite) warnings.add('图片将保留来源网址，请确认本站的分类对应关系。')
  function remap(value:unknown) {
    if (Array.isArray(value)) { value.forEach(remap); return }
    if (!record(value))return
    if (typeof value.url==='string') {
      if (crossSite && 'id' in value) value.id=0
      if (value.url.startsWith('#') && renamed.has(value.url.slice(1))) value.url='#'+renamed.get(value.url.slice(1))
    }
    if(typeof value.anchor==='string' && !('customClass' in value) && renamed.has(value.anchor)) value.anchor=renamed.get(value.anchor)
    Object.values(value).forEach(remap)
  }
  if (renamed.size || crossSite) remap(modules)
  return { modules,count,labels:[...names],warnings:[...warnings],title:typeof page?.title==='string'?page.title:'' }
}

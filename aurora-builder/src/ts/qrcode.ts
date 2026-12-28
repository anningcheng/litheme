import qrcode from 'qrcode-generator'

/** 由分享对话框在首次微信分享时加载。 */
export function svg(text: string): string {
  const code = qrcode(0, 'M')
  code.addData(text)
  code.make()
  return code.createSvgTag({ cellSize: 4, margin: 16, scalable: true })
}

import qrcode from 'qrcode-generator'

/** Loaded by the share dialog on the first WeChat share. */
export function svg(text: string): string {
  const code = qrcode(0, 'M')
  code.addData(text)
  code.make()
  return code.createSvgTag({ cellSize: 4, margin: 16, scalable: true })
}

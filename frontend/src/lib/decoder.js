// zxing-wasm is loaded when somebody opens the camera, and its WebAssembly file comes from this app, not from an outside server.
import { prepareZXingModule, readBarcodes } from 'zxing-wasm/reader'
import wasmUrl from 'zxing-wasm/reader/zxing_reader.wasm?url'

prepareZXingModule({ overrides: { locateFile: (path, prefix) => (path.endsWith('.wasm') ? wasmUrl : prefix + path) } })

/** Texts of the QR codes and Code 128 barcodes in a picture. The picture stays in the browser. */
export async function decode(picture) {
  const found = await readBarcodes(picture, { formats: ['QRCode', 'Code128'], tryHarder: true, maxNumberOfSymbols: 4 })
  return found.filter((x) => x.isValid).map((x) => x.text)
}

// Local fallback for Sp2dkPdf. Only the requested result may go to stdout.
import {buffer} from 'node:stream/consumers'
import {fileURLToPath} from 'node:url'

console.log = console.error
const [action, limit, pageNumber] = process.argv.slice(2)
const pdfjs = await import('pdfjs-dist/legacy/build/pdf.mjs').catch(() => process.exit(78))
const assets = fileURLToPath(new URL('../../', import.meta.resolve('pdfjs-dist/legacy/build/pdf.mjs')))

async function read(pdf) {
    const {info} = await pdf.getMetadata()
    if (info.EncryptFilterName) throw new Error('Encrypted PDF')
    if (action === 'pages') return String(pdf.numPages)
    if (pdf.numPages < 1 || pdf.numPages > Number(limit)) throw new Error('Invalid page count')

    if (action === 'text') {
        const pages = []
        for (let i = 1; i <= pdf.numPages; i++) {
            const page = await pdf.getPage(i)
            const {items} = await page.getTextContent()
            pages.push(items.map(item => item.str).join(' ').replace(/\s+/g, ' '))
            page.cleanup()
        }
        return pages.join('\f')
    }

    if (action !== 'page') throw new Error('Invalid operation')
    const page = await pdf.getPage(Number(pageNumber))
    const {width, height} = page.getViewport({scale:1})
    const viewport = page.getViewport({scale:1600 / Math.max(width, height)})
    const {canvas, context} = pdf.canvasFactory.create(Math.round(viewport.width), Math.round(viewport.height))
    await page.render({canvas, canvasContext:context, viewport}).promise
    return canvas.toBuffer('image/png')
}

try {
    const task = pdfjs.getDocument({
        data:new Uint8Array(await buffer(process.stdin)),
        standardFontDataUrl:assets + 'standard_fonts/',
        cMapUrl:assets + 'cmaps/',
        wasmUrl:assets + 'wasm/',
        maxImageSize:25000000,
        stopAtErrors:true,
        verbosity:0,
    })
    process.stdout.write(await read(await task.promise))
} catch {
    // Keep document contents and parser diagnostics out of application logs.
    process.exitCode = 1
}

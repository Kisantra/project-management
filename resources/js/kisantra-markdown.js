import MarkdownIt from 'markdown-it'

// Only the application's source map may create a link in a model response.
const markdown = new MarkdownIt({html:false, breaks:true, linkify:false})
    .disable(['link', 'image', 'autolink', 'reference'])

const escape = markdown.utils.escapeHtml
const sourcePath = /^\/projects(?:\/\d+(?:#ringkasan|\?lembar=[A-Z]#kertas-kerja))?$/

markdown.renderer.rules.text = (tokens, index, options, env) => {
    const text = escape(tokens[index].content)
    return text.replace(/\[(S\d+)\]/g, (match, code) => {
        const source = env.sources?.[code]
        if (!source || !sourcePath.test(source.url)) return match
        const label = escape(String(source.label || code))
        return '<a class="ka-cite" href="' + escape(source.url) + '" target="_blank" rel="noopener noreferrer" ' +
            'title="' + label + '" aria-label="Buka sumber ' + code + ' · ' + label + '">' + code + '</a>'
    })
}

markdown.renderer.rules.table_open = () =>
    '<div class="ka-table" role="region" aria-label="Tabel jawaban" tabindex="0"><table>\n'
markdown.renderer.rules.table_close = () => '</table></div>\n'

export function renderAnswer(value, sources) {
    return markdown.render(value, {sources})
}

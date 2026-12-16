import MarkdownIt from 'markdown-it'

// Only the application's source map may create a link in a model response.
const markdown = new MarkdownIt({html:false, breaks:true, linkify:false})
    .disable(['link', 'image', 'autolink', 'reference'])

const escape = markdown.utils.escapeHtml
const sourcePath = /^\/projects(?:\/\d+(?:#ringkasan|\?lembar=[A-Z]#kertas-kerja))?$/
const documentPath = /^\/tax-chat\/documents\/\d+\/[a-f0-9]{64}\/[a-f0-9]{64}(?:#page=\d+)?$/
const reference = /\[(S\d+|F\d+\/(?:P\d+|S\d+\/R\d+))\]/g
const isProject = source => /^\/projects\/\d+#ringkasan$/.test(source?.url) && !!source.label
const isDepartment = source => source?.url === '/projects' && source.kind === 'department' && !!source.label

// Older answers used ranges and consecutive citations. Only expand known project links.
function projectReferences(text, sources) {
    return text.replace(/\[S(\d+)\]\s*[-–—]\s*\[S(\d+)\]/g, (match, first, last) => {
        const count = Number(last) - Number(first) + 1
        if (count < 2 || count > 12 || !Number.isSafeInteger(count)) return match
        const codes = Array.from({length:count}, (_, i) => 'S' + (Number(first) + i))
        return codes.every(code => isProject(sources?.[code])) ? codes.map(code => '[' + code + ']').join(', ') : match
    }).replace(/\[(S\d+)\][ \t]*(?=\[(S\d+)\])/g, (match, a, b) =>
        isProject(sources?.[a]) && isProject(sources?.[b]) ? '[' + a + '], ' : match)
}

export function copyAnswer(value, sources) {
    return projectReferences(value, sources).replace(reference, (match, code) => {
        const source = sources?.[code]
        if (isProject(source) || isDepartment(source)) return source.label
        return documentPath.test(source?.url) ? '[' + source.label + ']' : match
    })
}

markdown.renderer.rules.text = (tokens, index, options, env) => {
    const text = escape(projectReferences(tokens[index].content, env.sources))
    return text.replace(reference, (match, code) => {
        const source = env.sources?.[code]
        if (!source) return match
        const label = escape(String(source.label || code))
        if (code.startsWith('F') && documentPath.test(source.url)) {
            return '<a class="ka-project-ref" href="' + escape(source.url) + '" target="_blank" rel="noopener noreferrer">' + label + '</a>'
        }
        if (!sourcePath.test(source.url)) return match
        if (isProject(source) || isDepartment(source)) {
            const title = isDepartment(source) ? 'Lihat proyek departemen' : 'Buka proyek'
            return '<a class="ka-project-ref" href="' + escape(source.url) + '" target="_blank" rel="noopener noreferrer" ' +
                'title="' + title + ' · ' + code + '">' + label + '</a>'
        }
        return '<a class="ka-cite" href="' + escape(source.url) + '" target="_blank" rel="noopener noreferrer" ' +
            'title="' + label + '" aria-label="Buka sumber ' + code + ' · ' + label + '">' + code + '</a>'
    })
}

markdown.renderer.rules.table_open = (tokens, index) => {
    const headings = []
    for (let i = index + 1; i < tokens.length && tokens[i].type !== 'thead_close'; i++) {
        if (tokens[i].type === 'inline') headings.push(tokens[i].content.toLowerCase().replaceAll('*','').trim())
    }
    const layout = headings.join('|') === 'proyek|status|tenggat|selisih' ? ' ka-deadlines' : ''
    return '<div class="ka-table' + layout + '" role="region" aria-label="Tabel jawaban" tabindex="0"><table>\n'
}
markdown.renderer.rules.table_close = () => '</table></div>\n'

export function renderAnswer(value, sources) {
    return markdown.render(value, {sources})
}

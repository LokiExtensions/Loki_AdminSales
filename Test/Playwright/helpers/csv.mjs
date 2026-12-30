export function parseCsv(content) {
    const records = [];
    let record = [];
    let field = '';
    let quoted = false;
    for (let index = 0; index < content.length; index++) {
        const character = content[index];
        if (character === '"') {
            if (quoted && content[index + 1] === '"') {
                field += '"';
                index++;
            } else {
                quoted = !quoted;
            }
        } else if (!quoted && character === ',') {
            record.push(field);
            field = '';
        } else if (!quoted && (character === '\n' || character === '\r')) {
            record.push(field);
            records.push(record);
            record = [];
            field = '';
            if (character === '\r' && content[index + 1] === '\n') {
                index++;
            }
        } else {
            field += character;
        }
    }
    if (quoted) {
        throw new Error('Unterminated quoted CSV record');
    }
    if (content.length && !content.endsWith('\n') && !content.endsWith('\r')) {
        record.push(field);
        records.push(record);
    }
    return records;
}

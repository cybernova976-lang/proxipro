// One two-bit style per UTF-16 position, like selectionStart/selectionEnd.
// Empty strings keep plain answers cheap to store in the undo history.
export const BOLD = 1, ITALIC = 2;
const compact = mask => /[123]/.test(mask) ? mask : '';

export function toggleStyle(mask, length, start, end, flag) {
    const styles = (mask || '').padEnd(length,'0').split('');
    const add = !styles.slice(start,end).every(s=>s & flag);
    for (let i=start;i<end;i++) styles[i] = String(add ? styles[i] | flag : styles[i] & ~flag);
    return compact(styles.join(''));
}

export function editStyles(mask, before, after) {
    if (!mask || before===after) return mask || '';
    let start=0, suffix=0;
    const limit=Math.min(before.length,after.length);
    while (start<limit && before[start]===after[start]) start++;
    while (start+suffix<limit && before[before.length-1-suffix]===after[after.length-1-suffix]) suffix++;
    const style=mask[start ? start-1 : 0] || '0';
    return compact(mask.slice(0,start)+style.repeat(after.length-start-suffix)+mask.slice(before.length-suffix));
}

export function runs(text,mask='') {
    const parts=[];
    for (let start=0;start<text.length;) {
        let end=start+1;
        while (end<text.length && mask[end]===mask[start]) end++;
        parts.push({text:text.slice(start,end),style:Number(mask[start]) || 0});
        start=end;
    }
    return parts;
}

export function fontSpec(size,style) {
    return (style & ITALIC ? 'italic ' : '')+(style & BOLD ? 'bold ' : '')+size+'px Arial, sans-serif';
}

export function isBoxedDate(item) {
    return item.cells===8 && (item.pattern==='date' || /date|naissance|jj.?mm.?aaaa|birth|dd.?mm.?yyyy/i.test((item.label || '')+' '+(item.name || '')));
}

export function isBoxedPhone(item) {
    return !!item.cells && /t[ée]l[ée]phone|portable|mobile|phone|\bt[ée]l\b/i.test((item.label || '')+' '+(item.name || ''));
}

// Keep the actual eight digits in the PDF, even if a formatted date is
// pasted into the editor. Never apply date parsing to arbitrary codes.
export function boxValue(text, item) {
    if (item.cells && item.pattern) {
        if (item.pattern==='date' && /^\d{4}-\d{2}-\d{2}$/.test(text.trim())) return text.trim().split('-').reverse().join('');
        const parts=item.pattern==='date'
            ? text.trim().match(/^(\d{1,2})[/.\s-](\d{1,2})[/.\s-](\d{4})$/)
            : text.trim().match(/^(\d{1,2})\s*[hH:]\s*(\d{2})$/);
        if (parts) return parts.slice(1).map(s=>s.padStart(2,'0')).join('');
        if ((item.pattern==='date' ? /^[\d/.\s-]*$/ : /^[\d:hH\s]*$/).test(text)) return text.replace(/\D/g,'');
    }
    if (item.cells===8 && !item.native && /^\d{2}[-/. ]\d{2}[-/. ]\d{4}$/.test(text)) return text.replace(/\D/g,'');
    if (isBoxedDate(item) && /^[\d/. -]*$/.test(text)) return text.replace(/\D/g,'');
    if (isBoxedPhone(item) && /^[\d().\s-]*$/.test(text)) return text.replace(/\D/g,'');
    return text;
}

export function formattedValue(value, item) {
    if (isBoxedDate(item)) return dateDisplay(value);
    if (item.cells && item.pattern==='time') return value.replace(/^(\d{2})(\d{2})$/,'$1:$2');
    return value;
}

// For preprinted separators, only digits are drawn. Never silently change a
// date such as 31/02 to the following month, or infer a missing digit.
export function pickerValue(value, item) {
    if (!item.cells || !item.pattern || value.length!==item.cells || /\D/.test(value)) return '';
    const a=Number(value.slice(0,2)), b=Number(value.slice(2,4));
    if (item.pattern==='time') return a<24 && b<60 ? formattedValue(value,item) : '';
    if (value.slice(4)==='0000') return '';
    const iso=value.slice(4)+'-'+value.slice(2,4)+'-'+value.slice(0,2);
    const date=new Date(iso+'T00:00:00Z');
    return Number.isFinite(date.getTime()) && date.toISOString().slice(0,10)===iso ? iso : '';
}

export function dateDisplay(value,separator='/') {
    return value.replace(/^(\d{2})(\d{2})(\d{4})$/,['$1','$2','$3'].join(separator));
}

export function layoutStyles(styles,before,after) {
    if (!styles || before===after) return styles;
    if (/^\d{8}$/.test(before) && after.length===10) {
        return styles.slice(0,2)+styles[1]+styles.slice(2,4)+styles[3]+styles.slice(4);
    }
    if (/^\d{8}$/.test(after)) {
        return compact(Array.from(before,(char,i)=>/\d/.test(char) ? styles[i] : '').join(''));
    }
    return editStyles(styles,before,after);
}

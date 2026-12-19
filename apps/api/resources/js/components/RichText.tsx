import { richText, type Span } from '@lumora/core';

function Spans({ spans }: { spans: Span[] }) {
    return (
        <>
            {spans.map((s, i) => {
                switch (s.t) {
                    case 'b': return <strong key={i}>{s.v}</strong>;
                    case 'i': return <em key={i}>{s.v}</em>;
                    case 'code': return <code key={i} className="rounded bg-black/5 px-1">{s.v}</code>;
                    case 'frac': return (
                        <span key={i} className="mx-0.5 inline-flex flex-col items-center align-middle text-[0.8em] leading-none" role="math" aria-label={`${s.n} over ${s.d}`}>
                            <span className="border-b border-current px-0.5">{s.n}</span><span className="px-0.5">{s.d}</span>
                        </span>
                    );
                    case 'sup': return <span key={i} role="math" aria-label={`${s.base} to the power ${s.exp}`}>{s.base}<sup>{s.exp}</sup></span>;
                    default: return <span key={i}>{s.v}</span>;
                }
            })}
        </>
    );
}

/** Lumi's formatting (shared parser in @lumora/core); never renders HTML from the text. */
export function RichText({ text, maths = true, className = '' }: { text: string; maths?: boolean; className?: string }) {
    return (
        <div className={`space-y-2 ${className}`}>
            {richText(text, maths).map((b, i) =>
                b.t === 'p' ? <p key={i}><Spans spans={b.spans} /></p>
                    : b.t === 'ul' ? <ul key={i} className="list-disc space-y-1 pl-5">{b.items.map((it, j) => <li key={j}><Spans spans={it} /></li>)}</ul>
                        : <ol key={i} className="list-decimal space-y-1 pl-5">{b.items.map((it, j) => <li key={j}><Spans spans={it} /></li>)}</ol>,
            )}
        </div>
    );
}

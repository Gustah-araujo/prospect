import ReactMarkdown from 'react-markdown';
import remarkGfm from 'remark-gfm';

interface Props {
    content: string;
}

/**
 * Renders one agent (assistant) message as markdown inside its chat
 * bubble — the model is the side that writes markdown, so only its
 * bubbles get the renderer; user bubbles stay plain text.
 *
 * Security: LLM output is untrusted input. It is parsed as pure
 * markdown with react-markdown's defaults — raw HTML in the output is
 * escaped (never becomes executable markup) and the default
 * urlTransform sanitizes dangerous URL schemes (javascript: and
 * friends) in links and images. `rehype-raw` is deliberately NOT
 * added — do not add it.
 *
 * `remark-gfm` enables the GitHub dialect (tables, task lists,
 * strikethrough) that models commonly emit. Typography comes from
 * `prose prose-sm` (@tailwindcss/typography); `.agent-prose`
 * (app.css) remaps the prose colors onto the design tokens, and
 * `max-w-none` lets the bubble control the width.
 */
export default function AgentMessage({ content }: Props) {
    return (
        <div className="agent-prose prose prose-sm max-w-none">
            <ReactMarkdown remarkPlugins={[remarkGfm]}>{content}</ReactMarkdown>
        </div>
    );
}

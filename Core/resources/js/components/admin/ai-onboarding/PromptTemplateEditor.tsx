import { useEffect, useRef } from 'react';
import { autocompletion, completionKeymap } from '@codemirror/autocomplete';
import { defaultKeymap, history, historyKeymap } from '@codemirror/commands';
import { EditorState, type Extension } from '@codemirror/state';
import { Decoration, DecorationSet, EditorView, ViewPlugin, keymap, placeholder as cmPlaceholder } from '@codemirror/view';
import type { ViewUpdate } from '@codemirror/view';

export interface PromptTemplateEditorProps {
    value: string;
    onChange: (value: string) => void;
    variables?: string[];
    placeholder?: string;
    dir?: 'ltr' | 'rtl' | 'auto';
    minHeight?: string;
    readOnly?: boolean;
}

function createVariablePlugin(variables: string[]) {
    return ViewPlugin.fromClass(
        class {
            decorations: DecorationSet;

            constructor(view: EditorView) {
                this.decorations = this.build(view);
            }

            update(update: ViewUpdate) {
                if (update.docChanged || update.viewportChanged) {
                    this.decorations = this.build(update.view);
                }
            }

            build(view: EditorView): DecorationSet {
                const marks = [];
                const text = view.state.doc.toString();
                const pattern = /\{\{\s*([a-zA-Z0-9_]+)\s*\}\}/g;
                let match: RegExpExecArray | null;
                while ((match = pattern.exec(text)) !== null) {
                    const name = match[1];
                    const className = variables.includes(name) ? 'cm-variable-valid' : 'cm-variable-unknown';
                    marks.push(
                        Decoration.mark({ class: className }).range(match.index, match.index + match[0].length),
                    );
                }
                return Decoration.set(marks);
            }
        },
        { decorations: (v) => v.decorations },
    );
}

function variableCompletions(variables: string[]) {
    return autocompletion({
        activateOnTyping: true,
        override: [
            (context) => {
                const before = context.matchBefore(/\{\{[a-zA-Z0-9_]*$/);
                if (!before && !context.explicit) {
                    return null;
                }

                const query = before ? before.text.replace(/^\{\{/, '').toLowerCase() : '';
                const options = variables
                    .filter((v) => v.toLowerCase().includes(query))
                    .map((label) => ({
                        label,
                        type: 'variable' as const,
                        apply: `{{${label}}}`,
                    }));

                return {
                    from: before ? before.from + 2 : context.pos,
                    options,
                    validFor: /^(\{\{)?[a-zA-Z0-9_]*$/,
                };
            },
        ],
    });
}

export function PromptTemplateEditor({
    value,
    onChange,
    variables = [],
    placeholder,
    dir = 'auto',
    minHeight = '12rem',
    readOnly = false,
}: PromptTemplateEditorProps) {
    const containerRef = useRef<HTMLDivElement>(null);
    const viewRef = useRef<EditorView | null>(null);
    const onChangeRef = useRef(onChange);
    onChangeRef.current = onChange;

    useEffect(() => {
        if (!containerRef.current) {
            return;
        }

        const extensions: Extension[] = [
            history(),
            keymap.of([...defaultKeymap, ...historyKeymap, ...completionKeymap]),
            EditorView.lineWrapping,
            EditorView.updateListener.of((update) => {
                if (update.docChanged) {
                    onChangeRef.current(update.state.doc.toString());
                }
            }),
            EditorView.theme({
                '&': {
                    fontSize: '13px',
                    fontFamily: 'ui-monospace, SFMono-Regular, Menlo, Monaco, Consolas, monospace',
                    border: '1px solid var(--color-border)',
                    borderRadius: '0.375rem',
                    backgroundColor: 'var(--color-card)',
                    minHeight,
                },
                '&.cm-focused': {
                    outline: '2px solid color-mix(in srgb, var(--color-brand) 35%, transparent)',
                    outlineOffset: '0px',
                },
                '.cm-content': {
                    padding: '0.75rem',
                    color: 'var(--color-foreground)',
                    caretColor: 'var(--color-foreground)',
                },
                '.cm-scroller': {
                    minHeight,
                },
                '.cm-gutters': {
                    display: 'none',
                },
                '.cm-variable-valid': {
                    color: 'var(--color-brand)',
                    fontWeight: '600',
                },
                '.cm-variable-unknown': {
                    color: 'var(--color-muted-foreground)',
                    textDecoration: 'underline dotted',
                },
            }),
        ];

        if (placeholder) {
            extensions.push(cmPlaceholder(placeholder));
        }

        if (variables.length > 0) {
            extensions.push(createVariablePlugin(variables));
            extensions.push(variableCompletions(variables));
        }

        if (readOnly) {
            extensions.push(EditorState.readOnly.of(true));
        }

        const state = EditorState.create({
            doc: value,
            extensions,
        });

        const view = new EditorView({
            state,
            parent: containerRef.current,
        });
        viewRef.current = view;

        return () => {
            view.destroy();
            viewRef.current = null;
        };
        // eslint-disable-next-line react-hooks/exhaustive-deps -- recreate only when structural props change
    }, [variables.join(','), minHeight, readOnly, placeholder]);

    useEffect(() => {
        const view = viewRef.current;
        if (!view) {
            return;
        }
        const current = view.state.doc.toString();
        if (current !== value) {
            view.dispatch({
                changes: { from: 0, to: current.length, insert: value },
            });
        }
    }, [value]);

    return (
        <div
            ref={containerRef}
            dir={dir}
            className="prompt-template-editor overflow-hidden rounded-md"
        />
    );
}

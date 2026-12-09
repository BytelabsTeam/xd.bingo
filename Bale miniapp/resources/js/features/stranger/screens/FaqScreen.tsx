import { useMemo, useState, type ReactNode } from 'react';
import { IconChevronLeft } from '@/components/ui/AppIcon';
import { goBack } from '@/features/stranger/controllers/navigationController';
import {
    parseInline,
    parseLegalBlocks,
    type LegalBlock,
} from '../components/LegalMarkdown';
import { FAQ_MD } from '../content/faq.md';

type FaqItem = {
    id: string;
    question: string;
    answer: LegalBlock[];
};

type FaqSection = {
    id: string;
    title: string;
    items: FaqItem[];
};

function buildFaqSections(source: string): FaqSection[] {
    const blocks = parseLegalBlocks(source);
    const sections: FaqSection[] = [];
    let section: FaqSection | null = null;
    let item: FaqItem | null = null;
    let sectionIdx = 0;
    let itemIdx = 0;

    const pushItem = () => {
        if (!section || !item) {
            return;
        }
        if (item.answer.length > 0 || item.question) {
            section.items.push(item);
        }
        item = null;
    };

    const pushSection = () => {
        pushItem();
        if (section && (section.items.length > 0 || section.title)) {
            sections.push(section);
        }
        section = null;
    };

    for (const block of blocks) {
        if (block.type === 'h1') {
            continue;
        }
        if (block.type === 'h2') {
            pushSection();
            section = {
                id: `sec-${sectionIdx++}`,
                title: block.text,
                items: [],
            };
            continue;
        }
        if (block.type === 'h3') {
            pushItem();
            if (!section) {
                section = {
                    id: `sec-${sectionIdx++}`,
                    title: '',
                    items: [],
                };
            }
            item = {
                id: `q-${itemIdx++}`,
                question: block.text,
                answer: [],
            };
            continue;
        }
        if (!item) {
            continue;
        }
        item.answer.push(block);
    }

    pushSection();
    return sections;
}

function renderAnswerBlocks(blocks: LegalBlock[]): ReactNode {
    return blocks.map((block, i) => {
        if (block.type === 'ul') {
            return (
                <ul key={i} className="fq-brutal__answer-list">
                    {block.items.map((entry, j) => (
                        <li key={j}>{parseInline(entry)}</li>
                    ))}
                </ul>
            );
        }
        if (block.type === 'p') {
            return (
                <p key={i} className="fq-brutal__answer-p">
                    {parseInline(block.text)}
                </p>
            );
        }
        return null;
    });
}

function FaqAccordionItem({
    item,
    open,
    onToggle,
}: {
    item: FaqItem;
    open: boolean;
    onToggle: () => void;
}) {
    return (
        <div className={`fq-brutal__item${open ? ' is-open' : ''}`}>
            <button
                type="button"
                className="fq-brutal__question"
                aria-expanded={open}
                onClick={onToggle}
            >
                <span className="fq-brutal__question-text">{item.question}</span>
                <span className="fq-brutal__chevron" aria-hidden="true">
                    <svg viewBox="0 0 24 24" width="18" height="18" fill="none" stroke="currentColor" strokeWidth="2.6" strokeLinecap="round" strokeLinejoin="round">
                        <polyline points="6 9 12 15 18 9" />
                    </svg>
                </span>
            </button>
            {open ? (
                <div className="fq-brutal__answer">
                    {renderAnswerBlocks(item.answer)}
                </div>
            ) : null}
        </div>
    );
}

export function FaqScreen() {
    const sections = useMemo(() => buildFaqSections(FAQ_MD), []);
    const [openId, setOpenId] = useState<string | null>(sections[0]?.items[0]?.id ?? null);

    return (
        <section id="screen-faq" className="screen screen-faq screen-faq--brutal active">
            <div className="fq-brutal">
                <header className="fq-brutal__header">
                    <button
                        type="button"
                        className="fq-brutal__icon-btn"
                        aria-label="بازگشت"
                        onClick={() => goBack()}
                    >
                        <IconChevronLeft width={22} height={22} />
                    </button>
                    <h1 className="fq-brutal__title">سوالات متداول</h1>
                    <span className="fq-brutal__header-spacer" aria-hidden="true" />
                </header>

                <div className="fq-brutal__intro">
                    <p className="fq-brutal__intro-text">
                        جواب سوال‌های پرتکرار دربارهٔ اپ، پلن‌ها و ایمنی اینجاست. روی هر سوال بزن تا باز بشه.
                    </p>
                </div>

                <div className="fq-brutal__sections">
                    {sections.map((section) => (
                        <section key={section.id} className="fq-brutal__section">
                            {section.title ? (
                                <h2 className="fq-brutal__section-title">{section.title}</h2>
                            ) : null}
                            <div className="fq-brutal__list">
                                {section.items.map((item) => (
                                    <FaqAccordionItem
                                        key={item.id}
                                        item={item}
                                        open={openId === item.id}
                                        onToggle={() =>
                                            setOpenId((prev) => (prev === item.id ? null : item.id))
                                        }
                                    />
                                ))}
                            </div>
                        </section>
                    ))}
                </div>
            </div>
        </section>
    );
}

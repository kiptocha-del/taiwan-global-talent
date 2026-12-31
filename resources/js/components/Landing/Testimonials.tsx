import { ArrowRight } from 'lucide-react';
import { useTranslation } from '@/context/LanguageContext';
import { courses } from '@/routes';

const questions = [
    {
        title: 'questions.q1Title',
        description: 'questions.q1Desc',
        link: 'questions.q1Link',
    },
    {
        title: 'questions.q2Title',
        description: 'questions.q2Desc',
        link: 'questions.q2Link',
    },
    {
        title: 'questions.q3Title',
        description: 'questions.q3Desc',
        link: 'questions.q3Link',
    },
] as const;

export default function Testimonials() {
    const { t } = useTranslation();

    return (
        <section id="stories"className="bg-surface px-5 py-28">
            <div className="mx-auto max-w-7xl">
                <div className="mx-auto max-w-3xl text-center">
                    <p className="text-sm font-extrabold text-accent">
                        {t('questions.eyebrow')}
                    </p>
                    <h2 className="mt-4 font-display text-4xl leading-tight font-black tracking-[-0.03em] text-ink md:text-5xl">
                        {t('questions.title')}
                    </h2>
                    <p className="mt-4 text-base leading-8 font-semibold text-muted">
                        {t('questions.lead')}
                    </p>
                </div>

                <div className="mt-16 grid gap-6 md:grid-cols-3">
                    {questions.map((question) => (
                        <article
                            key={question.title}
                            className="flex flex-col items-center rounded-md border border-border bg-surface p-8 text-center shadow-card"
                        >
                            <h3 className="font-display text-xl font-black text-ink">
                                {t(question.title)}
                            </h3>
                            <p className="mt-4 mb-8 text-sm leading-7 font-semibold text-muted">
                                {t(question.description)}
                            </p>
                            <a
                                href={courses.url()}
                                className="group mt-auto inline-flex items-center justify-center gap-2 rounded-full bg-brand-strong px-7 py-4 text-sm font-extrabold text-on-brand shadow-card transition hover:-translate-y-1 hover:bg-accent"
                            >
                                {t(question.link)}
                                <ArrowRight className="h-4 w-4 transition group-hover:translate-x-1"/>
                            </a>
                        </article>
                    ))}
                </div>
            </div>
        </section>
    );
}

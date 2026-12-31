import { useTranslation } from '@/context/LanguageContext';

const steps = [
    {
        image: '/images/landing/journey-study-group.webp',
        title: 'journey.step1Title',
        description: 'journey.step1Desc',
        backgroundClass: 'bg-accent-soft',
    },
    {
        image: '/images/landing/journey-classroom.webp',
        title: 'journey.step2Title',
        description: 'journey.step2Desc',
        backgroundClass: 'bg-status-info-soft',
    },
    {
        image: '/images/landing/journey-community.webp',
        title: 'journey.step3Title',
        description: 'journey.step3Desc',
        backgroundClass: 'bg-status-warning-soft',
    },
    {
        image: '/images/landing/journey-workplace.webp',
        title: 'journey.step4Title',
        description: 'journey.step4Desc',
        backgroundClass: 'bg-status-positive-soft',
    },
] as const;

export default function HowItWorks() {
    const { t } = useTranslation();

    return (
        <section
            id="journey"
            className="relative scroll-mt-20 overflow-hidden bg-canvas px-5 py-16 md:py-20"
        >
            <div className="mx-auto max-w-7xl">
                <div className="mx-auto max-w-3xl text-center">
                    <span className="inline-flex rounded-full bg-status-positive-soft px-4 pt-2 pb-1 text-sm font-extrabold text-status-positive">
                        {t('journey.badge')}
                    </span>
                    <h2 className="mt-5 font-display text-3xl leading-tight font-black tracking-[-0.03em] text-ink md:text-4xl">
                        {t('journey.title')}
                    </h2>
                    <p className="mt-4 text-lg leading-8 font-semibold text-muted">
                        {t('journey.lead')}
                    </p>
                </div>

                <div className="relative mt-16 grid gap-x-6 gap-y-10 sm:grid-cols-2 lg:grid-cols-4">
                    <div className="absolute top-28 right-[11%] left-[11%] hidden border-t-2 border-dashed border-border lg:block"/>
                    {steps.map((step, index) => (
                        <article
                            key={step.title}
                            className="relative flex flex-col items-center text-center"
                        >
                            <div
                                className={`relative aspect-square w-full max-w-62 overflow-hidden rounded-full shadow-card transition duration-300 hover:-translate-y-1 hover:shadow-panel motion-reduce:transition-none ${step.backgroundClass}`}
                            >
                                <img
                                    src={step.image}
                                    alt=""
                                    loading="lazy"
                                    className="absolute inset-x-0 top-0 h-[48%] w-full mask-b-from-66% object-cover object-[center_43%] saturate-[.72] [clip-path:ellipse(92%_100%_at_50%_0)]"
                                />
                                <span className="absolute top-[41%] left-1/2 flex h-9 w-9 -translate-x-1/2 items-center justify-center rounded-full bg-brand-strong text-sm font-black text-on-brand">
                                    {index + 1}
                                </span>
                                <h3 className="absolute inset-x-[12%] top-[60%] font-display text-xl leading-tight font-black text-balance text-ink lg:text-lg xl:text-xl">
                                    {t(step.title)}
                                </h3>
                            </div>
                            <p className="mt-5 max-w-72 text-base leading-7 font-semibold text-muted">
                                {t(step.description)}
                            </p>
                        </article>
                    ))}
                </div>
            </div>
        </section>
    );
}

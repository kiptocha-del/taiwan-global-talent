import { Head, Link } from '@inertiajs/react';
import { BadgeCheck, SearchX } from 'lucide-react';
import Footer from '@/components/Landing/Footer';
import Navbar from '@/components/Landing/Navbar';
import { useTranslation } from '@/context/LanguageContext';
import { home } from '@/routes';

interface VerifiedCertificate {
    code: string;
    name: string;
    module: string;
    course: string | null;
    level: string | null;
    issued_at: string;
}

interface Props {
    certificate: VerifiedCertificate | null;
}

export default function Verify({ certificate }: Props) {
    const { t, lang } = useTranslation();

    const details = certificate
        ? [
              { label: t('verify.awardedTo'), value: certificate.name },
              { label: t('verify.module'), value: certificate.module },
              { label: t('verify.course'), value: certificate.course },
              { label: t('verify.level'), value: certificate.level },
              {
                  label: t('verify.issuedOn'),
                  value: new Date(
                      `${certificate.issued_at}T00:00:00`,
                  ).toLocaleDateString(lang, {
                      year: 'numeric',
                      month: 'long',
                      day: 'numeric',
                  }),
              },
              { label: t('verify.code'), value: certificate.code },
          ].filter((detail) => detail.value)
        : [];

    return (
        <div className="landing-page bg-canvas font-sans text-ink antialiased selection:bg-highlight selection:text-ink">
            <Head title={t('verify.headTitle')} />
            <Navbar />

            <main className="px-5 py-24">
                <div className="mx-auto max-w-xl rounded-2xl border border-border bg-surface p-8 shadow-xs">
                    {certificate ? (
                        <>
                            <div className="flex items-center gap-3">
                                <BadgeCheck
                                    className="h-10 w-10 shrink-0 text-status-positive"
                                    aria-hidden="true"
                                />
                                <div>
                                    <h1 className="text-xl font-bold tracking-tight">
                                        {t('verify.validTitle')}
                                    </h1>
                                    <p className="text-sm text-muted">
                                        {t('verify.validBody')}
                                    </p>
                                </div>
                            </div>

                            <dl className="mt-8 divide-y divide-border">
                                {details.map((detail) => (
                                    <div
                                        key={detail.label}
                                        className="flex flex-col gap-1 py-3 sm:flex-row sm:justify-between sm:gap-6"
                                    >
                                        <dt className="text-sm text-muted">
                                            {detail.label}
                                        </dt>
                                        <dd className="text-sm font-semibold sm:text-right">
                                            {detail.value}
                                        </dd>
                                    </div>
                                ))}
                            </dl>
                        </>
                    ) : (
                        <div className="flex items-center gap-3">
                            <SearchX
                                className="h-10 w-10 shrink-0 text-status-danger"
                                aria-hidden="true"
                            />
                            <div>
                                <h1 className="text-xl font-bold tracking-tight">
                                    {t('verify.missingTitle')}
                                </h1>
                                <p className="text-sm text-muted">
                                    {t('verify.missingBody')}
                                </p>
                            </div>
                        </div>
                    )}

                    <Link
                        href={home()}
                        className="mt-8 inline-block text-sm font-semibold text-accent hover:underline"
                    >
                        {t('verify.backHome')}
                    </Link>
                </div>
            </main>

            <Footer />
        </div>
    );
}

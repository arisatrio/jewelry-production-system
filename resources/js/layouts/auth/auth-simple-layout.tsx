import { Link } from '@inertiajs/react';
import { home } from '@/routes';
import type { AuthLayoutProps } from '@/types';

export default function AuthSimpleLayout({
    children,
    title,
    description,
    backgroundImage,
}: AuthLayoutProps) {
    const hasBackgroundImage = Boolean(backgroundImage);

    if (hasBackgroundImage) {
        return (
            <div className="relative flex min-h-svh items-center justify-center overflow-hidden bg-black p-4 md:p-8">
                <div
                    className="absolute inset-0 bg-cover bg-center bg-no-repeat"
                    style={{
                        backgroundImage: `url(${backgroundImage})`,
                    }}
                />
                <div
                    aria-hidden="true"
                    className="absolute inset-0 bg-black/30"
                />

                <div className="relative z-10 grid w-full max-w-6xl overflow-hidden rounded-2xl shadow-2xl lg:min-h-[38rem] lg:grid-cols-2">
                    <div className="relative min-h-56 lg:min-h-full">
                        <div
                            className="absolute inset-0 bg-cover bg-center bg-no-repeat"
                            style={{
                                backgroundImage: `url(${backgroundImage})`,
                            }}
                        />
                    </div>

                    <div className="flex flex-col justify-center bg-white px-8 py-12 text-neutral-900 md:px-10 md:py-14 [&_button[aria-label]]:text-neutral-500 [&_button[type=submit]]:h-11 [&_input]:h-11 [&_input]:border-neutral-200 [&_input]:bg-white [&_input]:text-neutral-900 [&_input]:placeholder:text-neutral-400 [&_label]:text-base [&_label]:text-neutral-900">
                        <div className="mx-auto flex w-full max-w-md flex-col gap-10">
                            <div className="flex flex-col items-center gap-4">
                                <Link
                                    href={home()}
                                    className="flex flex-col items-center gap-1 font-medium"
                                >
                                    <img
                                        src="/images/logo.jpg"
                                        alt="Wanda"
                                        className="h-16 w-auto object-contain"
                                    />
                                    <span className="text-base font-semibold tracking-wide text-neutral-900">
                                        Production System
                                    </span>
                                    <span className="sr-only">
                                        {title || 'Wanda Production System'}
                                    </span>
                                </Link>

                                {(title || description) && (
                                    <div className="space-y-2 text-center">
                                        {title ? (
                                            <h1 className="text-xl font-medium">
                                                {title}
                                            </h1>
                                        ) : null}
                                        {description ? (
                                            <p className="text-center text-sm text-muted-foreground">
                                                {description}
                                            </p>
                                        ) : null}
                                    </div>
                                )}
                            </div>
                            {children}
                        </div>
                    </div>
                </div>
            </div>
        );
    }

    return (
        <div className="flex min-h-svh flex-col items-center justify-center gap-6 bg-background p-6 md:p-10">
            <div className="w-full max-w-sm">
                <div className="flex flex-col gap-8">
                    <div className="flex flex-col items-center gap-4">
                        <Link
                            href={home()}
                            className="flex flex-col items-center gap-1 font-medium"
                        >
                            <img
                                src="/images/logo.jpg"
                                alt="Wanda"
                                className="h-12 w-auto object-contain"
                            />
                            <span className="text-sm font-semibold tracking-wide text-foreground">
                                Production System
                            </span>
                            <span className="sr-only">
                                {title || 'Wanda Production System'}
                            </span>
                        </Link>

                        {(title || description) && (
                            <div className="space-y-2 text-center">
                                {title ? (
                                    <h1 className="text-xl font-medium">
                                        {title}
                                    </h1>
                                ) : null}
                                {description ? (
                                    <p className="text-center text-sm text-muted-foreground">
                                        {description}
                                    </p>
                                ) : null}
                            </div>
                        )}
                    </div>
                    {children}
                </div>
            </div>
        </div>
    );
}

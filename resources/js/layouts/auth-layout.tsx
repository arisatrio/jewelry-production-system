import AuthLayoutTemplate from '@/layouts/auth/auth-simple-layout';

export default function AuthLayout({
    title = '',
    description = '',
    backgroundImage,
    children,
}: {
    title?: string;
    description?: string;
    backgroundImage?: string;
    children: React.ReactNode;
}) {
    return (
        <AuthLayoutTemplate
            title={title}
            description={description}
            backgroundImage={backgroundImage}
        >
            {children}
        </AuthLayoutTemplate>
    );
}

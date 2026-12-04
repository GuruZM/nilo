import EmailVerificationNotificationController from '@/actions/App/Http/Controllers/Auth/EmailVerificationNotificationController';
import AuthNotice from '@/components/auth/auth-notice';
import AuthSubmitButton from '@/components/auth/auth-submit-button';
import TextLink from '@/components/text-link';
import AuthLayout from '@/layouts/auth-layout';
import { logout } from '@/routes';
import { Form, Head } from '@inertiajs/react';

export default function VerifyEmail({ status }: { status?: string }) {
    return (
        <AuthLayout
            title="Verify email"
            description="Please verify your email address by clicking on the link we just emailed to you."
        >
            <Head title="Email verification" />

            {status === 'verification-link-sent' && (
                <AuthNotice>
                    A new verification link has been sent to the email address
                    you provided during registration.
                </AuthNotice>
            )}

            <Form
                {...EmailVerificationNotificationController.store.form()}
                className="flex flex-col gap-6"
            >
                {({ processing }) => (
                    <AuthSubmitButton processing={processing}>
                        Resend verification email
                    </AuthSubmitButton>
                )}
            </Form>

            <p className="text-center text-sm text-muted-foreground">
                Wrong account?{' '}
                <TextLink href={logout()} className="font-medium">
                    Log out
                </TextLink>
            </p>
        </AuthLayout>
    );
}

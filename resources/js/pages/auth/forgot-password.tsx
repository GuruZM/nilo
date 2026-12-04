import PasswordResetLinkController from '@/actions/App/Http/Controllers/Auth/PasswordResetLinkController';
import AuthField from '@/components/auth/auth-field';
import AuthNotice from '@/components/auth/auth-notice';
import AuthSubmitButton from '@/components/auth/auth-submit-button';
import TextLink from '@/components/text-link';
import AuthLayout from '@/layouts/auth-layout';
import { login } from '@/routes';
import { Form, Head } from '@inertiajs/react';
import { Mail } from 'lucide-react';

export default function ForgotPassword({ status }: { status?: string }) {
    return (
        <AuthLayout
            title="Forgot password"
            description="Enter your email to receive a password reset link"
        >
            <Head title="Forgot password" />

            {status && <AuthNotice>{status}</AuthNotice>}

            <Form
                {...PasswordResetLinkController.store.form()}
                className="flex flex-col gap-6"
            >
                {({ processing, errors }) => (
                    <div className="grid gap-5">
                        <AuthField
                            id="email"
                            label="Email address"
                            icon={Mail}
                            type="email"
                            name="email"
                            required
                            autoFocus
                            autoComplete="email"
                            error={errors.email}
                        />

                        <AuthSubmitButton
                            className="mt-1"
                            processing={processing}
                            data-test="email-password-reset-link-button"
                        >
                            Email password reset link
                        </AuthSubmitButton>
                    </div>
                )}
            </Form>

            <p className="text-center text-sm text-muted-foreground">
                Remembered it?{' '}
                <TextLink href={login()} className="font-medium">
                    Back to log in
                </TextLink>
            </p>
        </AuthLayout>
    );
}

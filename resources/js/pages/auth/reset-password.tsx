import NewPasswordController from '@/actions/App/Http/Controllers/Auth/NewPasswordController';
import AuthField from '@/components/auth/auth-field';
import AuthSubmitButton from '@/components/auth/auth-submit-button';
import AuthLayout from '@/layouts/auth-layout';
import { Form, Head } from '@inertiajs/react';
import { Lock, Mail } from 'lucide-react';

interface ResetPasswordProps {
    token: string;
    email: string;
}

export default function ResetPassword({ token, email }: ResetPasswordProps) {
    return (
        <AuthLayout
            title="Reset password"
            description="Please enter your new password below"
        >
            <Head title="Reset password" />

            <Form
                {...NewPasswordController.store.form()}
                transform={(data) => ({ ...data, token, email })}
                resetOnSuccess={['password', 'password_confirmation']}
            >
                {({ processing, errors }) => (
                    <div className="grid gap-5">
                        <AuthField
                            id="email"
                            label="Email address"
                            icon={Mail}
                            type="email"
                            name="email"
                            autoComplete="email"
                            value={email}
                            readOnly
                            className="bg-muted/50"
                            error={errors.email}
                        />

                        <AuthField
                            id="password"
                            label="New password"
                            icon={Lock}
                            type="password"
                            name="password"
                            required
                            autoFocus
                            autoComplete="new-password"
                            hint="Use at least 8 characters."
                            error={errors.password}
                        />

                        <AuthField
                            id="password_confirmation"
                            label="Confirm password"
                            icon={Lock}
                            type="password"
                            name="password_confirmation"
                            required
                            autoComplete="new-password"
                            error={errors.password_confirmation}
                        />

                        <AuthSubmitButton
                            className="mt-1"
                            processing={processing}
                            data-test="reset-password-button"
                        >
                            Reset password
                        </AuthSubmitButton>
                    </div>
                )}
            </Form>
        </AuthLayout>
    );
}

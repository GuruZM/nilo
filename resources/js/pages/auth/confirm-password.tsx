import AuthField from '@/components/auth/auth-field';
import AuthSubmitButton from '@/components/auth/auth-submit-button';
import AuthLayout from '@/layouts/auth-layout';
import { store } from '@/routes/password/confirm';
import { Form, Head } from '@inertiajs/react';
import { Lock } from 'lucide-react';

export default function ConfirmPassword() {
    return (
        <AuthLayout
            title="Confirm it's you"
            description="You're still signed in. Before making a change this sensitive, enter your password to confirm it's really you."
        >
            <Head title="Confirm it's you" />

            <Form {...store.form()} resetOnSuccess={['password']}>
                {({ processing, errors }) => (
                    <div className="grid gap-5">
                        <AuthField
                            id="password"
                            label="Password"
                            icon={Lock}
                            type="password"
                            name="password"
                            required
                            autoFocus
                            autoComplete="current-password"
                            error={errors.password}
                        />

                        <AuthSubmitButton
                            className="mt-1"
                            processing={processing}
                            data-test="confirm-password-button"
                        >
                            Confirm password
                        </AuthSubmitButton>
                    </div>
                )}
            </Form>
        </AuthLayout>
    );
}

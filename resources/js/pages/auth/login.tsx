import AuthenticatedSessionController from '@/actions/App/Http/Controllers/Auth/AuthenticatedSessionController';
import AppleLoginButton from '@/components/apple-login-button';
import AuthField from '@/components/auth/auth-field';
import AuthNotice from '@/components/auth/auth-notice';
import AuthSubmitButton from '@/components/auth/auth-submit-button';
import GoogleLoginButton from '@/components/google-login-button';
import LinkedInLoginButton from '@/components/linkedin-login-button';
import PasskeyLoginButton from '@/components/passkey-login-button';
import TextLink from '@/components/text-link';
import { Checkbox } from '@/components/ui/checkbox';
import { Label } from '@/components/ui/label';
import AuthLayout from '@/layouts/auth-layout';
import { register } from '@/routes';
import { request } from '@/routes/password';
import { type SharedData } from '@/types';
import { Head, useForm, usePage } from '@inertiajs/react';
import { Lock, Mail } from 'lucide-react';
import { type FormEvent } from 'react';

interface LoginProps {
    status?: string;
    canResetPassword: boolean;
}

export default function Login({ status, canResetPassword }: LoginProps) {
    const { oauth, flash } = usePage<SharedData>().props;
    const { data, setData, post, processing, errors, reset } = useForm({
        email: '',
        password: '',
        remember: false,
    });

    const submit = (event: FormEvent<HTMLFormElement>): void => {
        event.preventDefault();

        post(AuthenticatedSessionController.store.url(), {
            onSuccess: () => reset('password'),
        });
    };

    return (
        <AuthLayout title="Sign in">
            <Head title="Log in" />

            {status && <AuthNotice>{status}</AuthNotice>}

            {flash.error && <AuthNotice tone="error">{flash.error}</AuthNotice>}

            <form onSubmit={submit} className="flex flex-col gap-6">
                <div className="grid gap-5">
                    <AuthField
                        id="email"
                        label="Email address"
                        icon={Mail}
                        type="email"
                        name="email"
                        required
                        autoFocus
                        tabIndex={1}
                        autoComplete="email webauthn"
                        value={data.email}
                        onChange={(event) =>
                            setData('email', event.target.value)
                        }
                        error={errors.email}
                    />

                    <AuthField
                        id="password"
                        label="Password"
                        icon={Lock}
                        type="password"
                        name="password"
                        required
                        tabIndex={2}
                        autoComplete="current-password"
                        value={data.password}
                        onChange={(event) =>
                            setData('password', event.target.value)
                        }
                        error={errors.password}
                        labelAside={
                            canResetPassword && (
                                <TextLink
                                    href={request()}
                                    className="text-sm font-medium"
                                    tabIndex={5}
                                >
                                    Forgot password?
                                </TextLink>
                            )
                        }
                    />

                    <div className="flex items-center gap-3">
                        <Checkbox
                            id="remember"
                            name="remember"
                            tabIndex={3}
                            checked={data.remember}
                            onCheckedChange={(checked) =>
                                setData('remember', checked === true)
                            }
                        />
                        <Label
                            htmlFor="remember"
                            className="text-sm font-normal text-muted-foreground"
                        >
                            Keep me signed in
                        </Label>
                    </div>

                    <AuthSubmitButton
                        className="mt-1"
                        tabIndex={4}
                        processing={processing}
                        data-test="login-button"
                    >
                        Log in
                    </AuthSubmitButton>
                </div>

                <p className="text-center text-sm text-muted-foreground sm:text-right">
                    New to Nilo?{' '}
                    <TextLink
                        href={register()}
                        className="font-medium"
                        tabIndex={5}
                    >
                        Create your free account
                    </TextLink>
                </p>
            </form>

            <div className="flex flex-col items-stretch gap-4">
                <div className="relative w-full">
                    <div className="absolute inset-0 flex items-center">
                        <span className="w-full border-t border-border" />
                    </div>
                    <div className="relative flex justify-center">
                        <span className="bg-card px-3 text-xs font-medium tracking-wider text-muted-foreground uppercase">
                            or
                        </span>
                    </div>
                </div>
                <div className="flex items-center justify-center gap-3">
                    <PasskeyLoginButton autofill iconOnly tabIndex={6} />
                    <GoogleLoginButton iconOnly tabIndex={7} />
                    {oauth.apple && <AppleLoginButton iconOnly tabIndex={8} />}
                    {oauth.linkedin && (
                        <LinkedInLoginButton iconOnly tabIndex={9} />
                    )}
                </div>
            </div>
        </AuthLayout>
    );
}

import { Form, Head, usePage } from '@inertiajs/react';
import InputError from '@/components/input-error';
import PasswordInput from '@/components/password-input';
import TextLink from '@/components/text-link';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Spinner } from '@/components/ui/spinner';
/* @chisel-registration */
import { register } from '@/routes';
/* @end-chisel-registration */
import { store } from '@/routes/login';
import { request } from '@/routes/password';
/* @chisel-passkeys */
import PasskeyVerify from '@/components/passkey-verify';
/* @end-chisel-passkeys */
import { useEffect, useRef, useState } from 'react';

type Props = {
    status?: string;
    canResetPassword: boolean;
};

export default function Login({ status, canResetPassword }: Props) {
    const { auth } = usePage()?.props || {};
    const [mousePos, setMousePos] = useState({ x: 0, y: 0 });
    const containerRef = useRef<HTMLDivElement>(null);

    if (auth?.user) {
        return null;
    }

    useEffect(() => {
        const handleMouseMove = (event: MouseEvent) => {
            if (!containerRef.current) return;
            const rect = containerRef.current.getBoundingClientRect();
            const x = ((event.clientX - rect.left) / rect.width) * 100;
            const y = ((event.clientY - rect.top) / rect.height) * 100;
            setMousePos({ x, y });
        };

        window.addEventListener('mousemove', handleMouseMove);
        return () => window.removeEventListener('mousemove', handleMouseMove);
    }, []);

    return (
        <>
            <Head title="Sign In – EEC Board Meeting Tracker" />

            {/* @chisel-passkeys */}
            <PasskeyVerify />
            {/* @end-chisel-passkeys */}

            <style>{`
                .eec-grid-bg {
                    position: fixed;
                    inset: 0;
                    width: 100vw;
                    height: 100vh;
                    background-color: #FFFFFF;
                    background-image:
                        linear-gradient(#E9EEF0 1px, transparent 1px),
                        linear-gradient(90deg, #E9EEF0 1px, transparent 1px);
                    background-size: 30px 30px;
                    z-index: 0;
                }
                .eec-glow {
                    position: fixed;
                    width: 320px;
                    height: 320px;
                    background: radial-gradient(circle, rgba(0, 173, 197, 0.10) 0%, transparent 70%);
                    border-radius: 50%;
                    pointer-events: none;
                    z-index: 1;
                    transition: transform 0.15s ease-out;
                    will-change: transform;
                }
                .eec-card {
                    position: relative;
                    z-index: 10;
                    width: 100%;
                    max-width: 450px;
                    background: #FFFFFF;
                    border: 1px solid #E1E5E9;
                    border-radius: 16px;
                    box-shadow: 0 24px 48px -12px rgba(0, 81, 95, 0.12);
                    padding: 40px;
                }
                .eec-card-input {
                    background: #FFFFFF;
                    border: 1px solid #E1E5E9;
                    color: #1A1A1A;
                }
                .eec-card-input:focus {
                    border-color: #00ADC5;
                    box-shadow: 0 0 0 3px rgba(0, 173, 197, 0.15);
                    outline: none;
                }
                .eec-card-input::placeholder {
                    color: #8A939B;
                }
                .eec-btn-primary {
                    background: #00ADC5;
                    color: #FFFFFF;
                }
                .eec-btn-primary:hover:not(:disabled) {
                    background: #008FA3;
                    box-shadow: 0 0 20px rgba(0, 173, 197, 0.4);
                }
                .eec-btn-primary:active:not(:disabled) {
                    transform: scale(0.98);
                }
                .eec-fade-in {
                    animation: eec-fade-in 0.8s ease-out forwards;
                }
                @keyframes eec-fade-in {
                    from { opacity: 0; transform: translateY(20px); }
                    to { opacity: 1; transform: translateY(0); }
                }
                .eec-footer {
                    position: fixed;
                    bottom: 0;
                    left: 0;
                    right: 0;
                    z-index: 10;
                    padding: 24px;
                    text-align: center;
                }
                html, body {
                    overflow: hidden !important;
                }
                @media (max-width: 640px) {
                    .eec-card {
                        padding: 28px;
                        max-width: 100%;
                        border-radius: 12px;
                    }
                    .eec-glow {
                        width: 200px;
                        height: 200px;
                    }
                }
            `}</style>

            <div
                ref={containerRef}
                className="fixed inset-0 w-full overflow-hidden overflow-y-hidden"
            >
                {/* Animated matrix grid background */}
                <div className="eec-grid-bg" />
                <div
                    className="eec-glow"
                    style={{
                        transform: `translate(${mousePos.x - 50}%, ${mousePos.y - 50}%)`,
                    }}
                />

                {/* Centered Login Card */}
                <div className="flex items-center justify-center h-full w-full p-8 lg:p-0">
                    <div className="eec-card eec-fade-in flex-shrink-0" style={{ animationDelay: '0.2s' }}>
                        {/* EEC Logo */}
                        <div className="flex justify-center mb-6">
                            <img
                                src="/images/eec-icon-v2.png"
                                alt="EEC Logo"
                                className="w-12 h-12 object-contain drop-shadow-sm"
                                loading="eager"
                            />
                        </div>
                        <div className="text-center mb-8">
                            <h1 className="text-2xl font-bold text-[#00515F] tracking-tight mb-2">Welcome Back</h1>
                            <p className="text-[#4A5568] text-sm">Sign in to access your Board Meeting Management workspace.</p>
                        </div>

                        <Form
                            {...store.form()}
                            resetOnSuccess={['password']}
                            className="space-y-5"
                        >
                            {({ processing, errors }) => (
                                <>
                                    {status && (
                                        <div className="mb-4 p-3 rounded-lg bg-green-50 border border-green-100 text-center text-sm font-medium text-green-700">
                                            {status}
                                        </div>
                                    )}

                                    <div className="grid gap-2">
                                        <Label htmlFor="email">Email address</Label>
                                        <Input
                                            id="email"
                                            type="email"
                                            name="email"
                                            required
                                            autoFocus
                                            tabIndex={1}
                                            autoComplete="email"
                                            placeholder="email@example.com"
                                            className="eec-card-input h-10"
                                        />
                                        <InputError message={errors.email} />
                                    </div>

                                    <div className="grid gap-2">
                                        <div className="flex items-center justify-between">
                                            <Label htmlFor="password">Password</Label>
                                            {canResetPassword && (
                                                <TextLink
                                                    href={request()}
                                                    className="text-xs text-[#00ADC5] hover:text-[#008FA3]"
                                                    tabIndex={5}
                                                >
                                                    Forgot your password?
                                                </TextLink>
                                            )}
                                        </div>
                                        <PasswordInput
                                            id="password"
                                            name="password"
                                            required
                                            tabIndex={2}
                                            autoComplete="current-password"
                                            placeholder="Password"
                                            className="eec-card-input h-10"
                                        />
                                        <InputError message={errors.password} />
                                    </div>

                                    <div className="flex items-center space-x-3">
                                        <Checkbox
                                            id="remember"
                                            name="remember"
                                            tabIndex={3}
                                        />
                                        <Label htmlFor="remember">Remember me</Label>
                                    </div>

                                    <Button
                                        type="submit"
                                        className="eec-btn-primary w-full h-10 font-semibold tracking-wide mt-4 shadow-lg"
                                        tabIndex={4}
                                        disabled={processing}
                                        data-test="login-button"
                                    >
                                        {processing && <Spinner className="size-4 mr-2" />}
                                        Sign In
                                        {!processing && <span className="flex items-center gap-1"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="2" strokeLinecap="round" strokeLinejoin="round" className="size-4"><path d="M5 12h14"/><path d="m12 5 7 7-7 7"/></svg>Next</span>}
                                    </Button>
                                </>
                            )}
                        </Form>

                        {/* @chisel-registration */}
                        <div className="mt-8 text-center text-sm text-[#6B7280]">
                            Don't have an account?{' '}
                            <TextLink href={register()} tabIndex={5} className="text-[#00515F] font-medium hover:text-[#008FA3] underline underline-offset-2">
                                Sign up
                            </TextLink>
                        </div>
                        {/* @end-chisel-registration */}
                    </div>
                </div>

                <footer className="eec-footer">
                    <div className="text-xs text-[#6B7280]">
                        <span>© {new Date().getFullYear()} Ethiopian Engineering Corporation. All rights reserved.</span>
                    </div>
                    <div className="text-xs text-[#00515F]/60 font-medium mt-1">
                        Secure Access &bull; EEC Board Meeting Tracker
                    </div>
                </footer>
            </div>
        </>
    );
}

Login.layout = {
    title: 'Sign In – EEC Board Meeting Tracker',
    description: 'Sign in to your Board Meeting Management workspace',
};

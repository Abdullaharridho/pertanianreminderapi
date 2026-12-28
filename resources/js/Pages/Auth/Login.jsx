import { Head, useForm } from '@inertiajs/react';

export default function Login() {
    const { data, setData, post, processing, errors } = useForm({
        username: '',
        password: '',
        remember: false,
    });

    const submit = (e) => {
        e.preventDefault();
        post('/login');
    };

    return (
        <>
            <Head title="Login Admin" />
            <div
                className="relative min-h-screen flex items-center justify-center bg-cover bg-bottom p-4"
                style={{ backgroundImage: "url('/images/sawah.png')" }}
            >
                <div className="absolute inset-0 bg-green-950/30" />
                <form onSubmit={submit} className="relative w-full max-w-sm bg-white/95 backdrop-blur rounded-2xl shadow-2xl p-8">
                    <h1 className="text-2xl font-bold text-green-900">Login Admin</h1>
                    <p className="text-sm text-gray-500 mb-6">Pertanian Reminder — khusus administrator</p>

                    {(errors.username || errors.password) && (
                        <div className="mb-4 rounded-lg bg-red-100 text-red-800 text-sm px-3 py-2">
                            {errors.username || errors.password}
                        </div>
                    )}

                    <label htmlFor="username" className="block text-sm font-semibold text-gray-700 mb-1">Username</label>
                    <input
                        id="username"
                        type="text"
                        autoFocus
                        autoComplete="username"
                        value={data.username}
                        onChange={(e) => setData('username', e.target.value)}
                        className="w-full mb-4 px-3 py-2 border border-gray-300 rounded-lg focus:outline-none focus:ring-2 focus:ring-green-600"
                    />

                    <label htmlFor="password" className="block text-sm font-semibold text-gray-700 mb-1">Password</label>
                    <input
                        id="password"
                        type="password"
                        autoComplete="current-password"
                        value={data.password}
                        onChange={(e) => setData('password', e.target.value)}
                        className="w-full mb-4 px-3 py-2 border border-gray-300 rounded-lg focus:outline-none focus:ring-2 focus:ring-green-600"
                    />

                    <label className="flex items-center gap-2 text-sm text-gray-700 mb-5">
                        <input
                            type="checkbox"
                            checked={data.remember}
                            onChange={(e) => setData('remember', e.target.checked)}
                        />
                        Ingat saya
                    </label>

                    <button
                        type="submit"
                        disabled={processing}
                        className="w-full py-3 rounded-lg bg-green-600 hover:bg-green-700 disabled:opacity-60 text-white font-semibold"
                    >
                        {processing ? 'Memproses...' : 'Masuk'}
                    </button>
                </form>
            </div>
        </>
    );
}

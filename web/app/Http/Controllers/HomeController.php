<?php

namespace App\Http\Controllers;

class HomeController extends Controller
{
    /** APK do app Android publicado para download (fora do git; copiado manualmente no servidor). */
    public const ANDROID_APK = 'downloads/prestacao-contas.apk';

    public function index()
    {
        if (session('isLoggedIn')) {
            return redirect('/accountability');
        }

        $apkPath = self::androidApkPath();

        return view('home.index', [
            'apkAvailable' => is_file($apkPath),
            'apkSizeMb'    => is_file($apkPath) ? round(filesize($apkPath) / 1024 / 1024, 1) : null,
        ]);
    }

    public function downloadAndroid()
    {
        $apkPath = self::androidApkPath();
        if (! is_file($apkPath)) {
            abort(404);
        }

        return response()->download($apkPath, 'prestacao-de-contas.apk', [
            'Content-Type' => 'application/vnd.android.package-archive',
        ]);
    }

    public static function androidApkPath(): string
    {
        return storage_path('app/' . self::ANDROID_APK);
    }
}

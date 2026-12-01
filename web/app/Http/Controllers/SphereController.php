<?php

namespace App\Http\Controllers;

use App\Enums\Sphere;
use App\Support\ActiveSphere;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * Seletor de esfera (Estadual/Federal) da sidebar.
 */
class SphereController extends Controller
{
    /** Telas de detalhe pertencem a uma prestação de uma esfera; ao trocar, volta para a lista da seção. */
    private const SECTION_ROOTS = ['accountability', 'history', 'historico-anual', 'review', 'pendencias'];

    public function switch(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'sphere' => ['required', Rule::in(Sphere::values())],
        ]);

        ActiveSphere::set(Sphere::from($data['sphere']));

        return redirect($this->sectionRoot((string) url()->previous()));
    }

    private function sectionRoot(string $previousUrl): string
    {
        $path    = trim((string) parse_url($previousUrl, PHP_URL_PATH), '/');
        $segment = explode('/', $path)[0] ?? '';

        return in_array($segment, self::SECTION_ROOTS, true) ? '/' . $segment : '/accountability';
    }
}

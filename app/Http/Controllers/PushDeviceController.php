<?php

namespace App\Http\Controllers;

use App\Models\PushDevice;
use App\Models\WorkingPaper;
use App\Services\WebPush\PushSender;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class PushDeviceController extends Controller
{
    private function requireStaff(Request $request): void
    {
        abort_if($request->user()->status !== 'active' || $request->user()->hasRole('client'), 403);
    }

    public function state(Request $request, PushSender $sender): JsonResponse
    {
        $this->requireStaff($request);
        $device = PushDevice::where('user_id', $request->user()->id)
            ->where('device_key', $request->cookie(PushDevice::COOKIE))->first();

        return response()->json([
            'publicKey' => $sender->keys()['publicKey'] ?? null,
            'endpoint' => $device?->readSubscription()['endpoint'] ?? null,
        ])->header('Cache-Control', 'private, no-store');
    }

    public function store(Request $request, PushSender $sender): JsonResponse
    {
        $this->requireStaff($request);
        abort_unless($sender->keys(), 503);
        $data = $request->validate([
            'endpoint' => ['required', 'string', 'max:2048', 'url:https'],
            'keys' => ['required', 'array:p256dh,auth'],
            'keys.p256dh' => ['required', 'regex:/^B[A-Za-z0-9_-]{86}$/D'],
            'keys.auth' => ['required', 'regex:/^[A-Za-z0-9_-]{22}$/D'],
        ]);
        // Only deliver to browser push services. Never follow a subscriber-supplied URL elsewhere.
        $url = parse_url($data['endpoint']);
        $host = strtolower($url['host'] ?? '');
        $knownHost = in_array($host, ['fcm.googleapis.com', 'updates.push.services.mozilla.com', 'web.push.apple.com'], true)
            || Str::endsWith($host, ['.push.apple.com', '.notify.windows.com', '.push.services.mozilla.com']);
        if (! $knownHost || isset($url['user']) || isset($url['pass']) || ($url['port'] ?? 443) !== 443) {
            throw ValidationException::withMessages(['endpoint' => 'Layanan push browser ini belum didukung.']);
        }

        $key = $request->cookie(PushDevice::COOKIE) ?? (string) Str::uuid();
        // Avoid decrypting the old value during Eloquent's dirty check when re-registering.
        $device = PushDevice::select('id', 'user_id', 'device_key')->firstOrNew(['device_key' => $key]);
        abort_if($device->exists && $device->user_id != $request->user()->id, 409);
        try {
            $device->fill([
                'user_id' => $request->user()->id, 'endpoint_hash' => hash('sha256', $data['endpoint']),
                'subscription' => $data + ['contentEncoding' => 'aes128gcm'],
            ])->save();
        } catch (UniqueConstraintViolationException) {
            abort(409, 'Pendaftaran perangkat berubah. Coba aktifkan kembali.');
        }

        return response()->json(['active' => true])
            ->cookie(PushDevice::COOKIE, $key, 60 * 24 * 365, '/', null, config('session.secure') ?? $request->isSecure(), true, false, 'lax');
    }

    public function destroy(Request $request): JsonResponse
    {
        $this->requireStaff($request);
        PushDevice::where('user_id', $request->user()->id)->where('device_key', $request->cookie(PushDevice::COOKIE))->delete();

        return response()->json(['active' => false])->withoutCookie(PushDevice::COOKIE, '/');
    }

    public function open(Request $request, WorkingPaper $paper): RedirectResponse
    {
        $this->requireStaff($request);
        abort_unless(WorkingPaper::canView($paper->project, $request->user()), 403);
        $sheet = collect(WorkingPaper::SHEETS)->search(fn ($definition) => $definition['index'] === $paper->index_code && $definition['type'] === $paper->type);
        abort_if($sheet === false, 404);

        return redirect()->to(route('filament.admin.resources.projects.view', ['record' => $paper->project_id, 'lembar' => $sheet], false).'#kertas-kerja');
    }
}

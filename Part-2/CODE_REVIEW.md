# Code review (Part 2)

## The code under review

```php
public function updatePool(Request $request, $minerId)
{
    $miner = Miner::find($minerId);
    $miner->pool_url = $request->pool_url;
    $miner->worker = $request->worker;
    $miner->save();
    return back();
}

public function avatar(Request $request)
{
    $file = $request->file('avatar');
    $file->move(public_path('uploads'), $file->getClientOriginalName());
    return back();
}
```

## Problems in `updatePool`

1. **No authorization, so any user can change any miner (IDOR).** Nothing checks that the miner belongs to the logged-in user. Anyone can loop over `minerId = 1..N` and point every miner at their own pool. That steals the hashrate, which is real money. It's the worst bug here.
2. **No validation.** `pool_url` and `worker` are stored as they arrive. They can be empty, megabytes long, or a non-stratum URL such as `http://169.254.169.254/` or `javascript:`. If the app or the miner later connects to the URL, that's an SSRF risk. If the URL is printed without escaping, it's a stored XSS risk.
3. **Missing fields wipe data.** `$request->pool_url` is `null` when the field isn't sent. The column is then set to `NULL`, or the save fails with a DB error and a 500.
4. **`Miner::find()` can return `null`.** An unknown ID causes "property on null", so a 500 instead of a 404. It also reveals which IDs exist.
5. **`$request->pool_url` is a magic property.** It reads from the query string, the body, JSON or the route parameters, whichever matches. Use `$request->validated()` so only checked fields can reach the model.
6. **No audit trail or rate limit.** Changing a pool redirects payouts, so it's a security-sensitive action. It should record who changed what, from where and when, and be throttled. There's no feedback message for the user either.
7. **Smaller points:** `$minerId` has no type and the method has no return type. `back()` relies on the `Referer` header, so a named route is safer. The route also needs `auth`, and must be `PATCH`/`PUT` (never `GET`) so CSRF protection applies.

## Problems in `avatar`

1. **Remote code execution.** No file type is checked, and the file goes into `public/`, which the web server serves. Uploading `shell.php` and then opening `/uploads/shell.php` runs it. That is full server takeover.
2. **Stored XSS.** Even if PHP can't run, `evil.html` or `evil.svg` with a `<script>` is served from the app's own origin. That gives access to sessions and CSRF tokens.
3. **The client's filename is trusted.** Symfony's `move()` strips directory parts, so `../` doesn't escape the folder, but the name is still attacker-controlled:
   * Two users uploading `avatar.png` overwrite each other. Anyone can replace another user's picture, or files like `.htaccess` or `index.php` in `uploads/`.
   * The original name can leak personal data (`john-passport-scan.jpg`). The URL is guessable, so anyone can browse everyone's uploads.
4. **No null check.** If the request has no file, `$request->file('avatar')` is `null` and `->move()` causes a 500.
5. **No size or dimension limit.** Big files fill the disk. A small "decompression bomb" image can exhaust memory when it's decoded.
6. **The original bytes are kept.** EXIF data stays in the file, including the GPS location of a phone photo. Polyglot files (valid image plus a payload) survive.
7. **The upload isn't linked to the user.** Nothing is saved on the user record, so the app can't tell which file is whose. Old avatars are never deleted.
8. **No auth or rate limit** on the route, and no success message.
9. **Writing into `public/`** means the web user needs write access to the code directory. That breaks the "code is read-only for `www-data`" rule from the deployment notes.

## Fixed version

### Routes

```php
// routes/web.php
Route::middleware(['auth', 'verified'])->group(function () {
    Route::patch('/miners/{miner}/pool', [MinerController::class, 'updatePool'])
        ->middleware('throttle:10,1')
        ->name('miners.pool.update');

    Route::post('/profile/avatar', [ProfileController::class, 'avatar'])
        ->middleware('throttle:5,1')
        ->name('profile.avatar.update');

    Route::get('/profile/avatar', [ProfileController::class, 'showAvatar'])
        ->name('profile.avatar.show');
});
```

### Policy

```php
// app/Policies/MinerPolicy.php
public function update(User $user, Miner $miner): bool
{
    return $miner->user_id === $user->id;
}
```

### `updatePool`

```php
use App\Models\Miner;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Log;

public function updatePool(Request $request, Miner $miner): RedirectResponse
{
    // Route model binding already returns 404 for an unknown ID.
    // A miner owned by someone else gets a 403.
    Gate::authorize('update', $miner);

    $validated = $request->validate([
        // stratum+tcp://host:port or stratum+ssl://host:port, nothing else.
        'pool_url' => ['required', 'string', 'max:255',
            'regex:/^stratum\+(tcp|ssl):\/\/[A-Za-z0-9](?:[A-Za-z0-9.-]{0,251}[A-Za-z0-9])?:[0-9]{1,5}$/'],
        'worker'   => ['required', 'string', 'max:64', 'regex:/^[A-Za-z0-9._-]+$/'],
    ]);

    $old = $miner->only(['pool_url', 'worker']);

    // Only validated keys are assigned. pool_url and worker are in $fillable, user_id is not.
    $miner->fill($validated);

    if (! $miner->isDirty()) {
        return redirect()->route('miners.show', $miner)->with('status', 'Nothing changed.');
    }

    $miner->save();

    Log::info('Miner pool changed', [
        'user_id'  => $request->user()->id,
        'miner_id' => $miner->id,
        'old'      => $old,
        'new'      => $miner->only(['pool_url', 'worker']),
        'ip'       => $request->ip(),
    ]);

    return redirect()->route('miners.show', $miner)->with('status', 'Pool updated.');
}
```

In a real app the validation goes into a `FormRequest`, with `authorize()` calling the policy. The audit record goes into its own table rather than the log. It's kept inline here so the fix can be read in one place.

### `avatar`

```php
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\Response;

public function avatar(Request $request): RedirectResponse
{
    $request->validate([
        'avatar' => [
            'required', 'file', 'max:2048',                       // KB
            'extensions:jpg,jpeg,png,webp',                       // the name the client sent...
            'mimetypes:image/jpeg,image/png,image/webp',          // ...and the type sniffed from the actual bytes
            'dimensions:min_width=32,min_height=32,max_width=4000,max_height=4000', // decompression-bomb guard
        ],
    ]);

    // Re-encode the image. This throws away the original bytes, so EXIF/GPS data,
    // polyglot payloads and anything else hidden in the file are gone.
    $source = @imagecreatefromstring((string) file_get_contents($request->file('avatar')->getRealPath()));

    if ($source === false) {
        throw ValidationException::withMessages(['avatar' => 'The image could not be read.']);
    }

    ob_start();
    imagejpeg(imagescale($source, 256), null, 85);   // 256px wide, aspect ratio kept
    $jpeg = ob_get_clean();

    // The server picks the name, and the file goes on the private disk (storage/app/private), not public/.
    $name = Str::random(40).'.jpg';
    Storage::disk('local')->put("avatars/{$name}", $jpeg);

    $user = $request->user();
    $previous = $user->avatar_path;
    $user->forceFill(['avatar_path' => $name])->save();

    if ($previous !== null) {
        Storage::disk('local')->delete("avatars/{$previous}");
    }

    return back()->with('status', 'Profile picture updated.');
}

/**
 * Serves the avatar through PHP with fixed, safe headers. Nothing in public/ is user-supplied.
 */
public function showAvatar(Request $request): Response
{
    $name = $request->user()->avatar_path;

    abort_unless($name !== null && preg_match('/^[A-Za-z0-9]{40}\.jpg$/', $name) === 1, 404);
    abort_unless(Storage::disk('local')->exists("avatars/{$name}"), 404);

    return response(Storage::disk('local')->get("avatars/{$name}"), 200, [
        'Content-Type'            => 'image/jpeg',   // always this, never taken from the upload
        'X-Content-Type-Options'  => 'nosniff',
        'Content-Security-Policy' => "default-src 'none'; sandbox",
        'Cache-Control'           => 'private, max-age=300',
    ]);
}
```

## Why each fix closes its hole

| Problem | Fix |
|---|---|
| Any user can edit any miner | `Gate::authorize('update', $miner)` and an ownership check in the policy |
| Unknown ID gives a 500 | Route model binding (`Miner $miner`) returns a 404 |
| Bad or missing input | `validate()` with `required`, length limits and a strict stratum regex. Only `validated()` keys reach the model |
| Silent pool hijack | Audit log entry, throttle, `PATCH` route with CSRF |
| PHP/HTML upload runs | Extension and sniffed MIME allow-list, image re-encoded, stored outside `public/` |
| Filename collisions, PII in names, guessable URLs | The server picks a random name. The client's name is never used |
| EXIF and polyglots | GD re-encode to a fresh JPEG |
| Disk or memory exhaustion | `max:2048`, dimension cap, throttle, old file deleted |
| Upload not linked to the user | `avatar_path` saved on the user, served only through an authenticated route |

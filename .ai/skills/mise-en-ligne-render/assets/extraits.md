# Extraits à coller dans le projet

Copies exactes du projet du professeur mis en ligne chez Render. Colle chaque bloc tel quel, avec ses commentaires.

## 1. `config/database.php`, dans `connections`, juste après le `],` qui ferme `sqlite`

```php
        // La base en ligne, chez Turso. En local, on reste sur SQLite.
        'turso' => [
            'driver' => 'turso',
            'db_url' => str_replace('libsql://', 'https://', (string) env('TURSO_DATABASE_URL')),
            'access_token' => env('TURSO_AUTH_TOKEN'),
            'db_replica' => null,
            'prefix' => '',
            'foreign_key_constraints' => true,
            'sticky' => true,
        ],
```

## 2. `config/filesystems.php`, à la place du disque `public` (de `'public' => [` jusqu'au `],` qui le ferme)

```php
        // En local, les fichiers publics restent dans storage/app/public.
        // En ligne (PUBLIC_DISK=s3), ils partent dans un bucket compatible S3,
        // et l'application les renvoie elle-même à l'adresse /fichiers/... (routes/web.php).
        'public' => env('PUBLIC_DISK', 'local') === 's3' ? [
            'driver' => 's3',
            'key' => env('AWS_ACCESS_KEY_ID'),
            'secret' => env('AWS_SECRET_ACCESS_KEY'),
            'region' => env('AWS_DEFAULT_REGION'),
            'bucket' => env('AWS_BUCKET'),
            'endpoint' => env('AWS_ENDPOINT'),
            'use_path_style_endpoint' => env('AWS_USE_PATH_STYLE_ENDPOINT', false),
            'url' => rtrim((string) env('APP_URL', 'http://localhost'), '/').'/fichiers',
            'throw' => true,
            'report' => false,
        ] : [
            'driver' => 'local',
            'root' => storage_path('app/public'),
            'url' => rtrim((string) env('APP_URL', 'http://localhost'), '/').'/storage',
            'visibility' => 'public',
            'throw' => false,
            'report' => false,
        ],
```

## 3. `routes/web.php`, tout en bas, après la dernière ligne

Ajoute aussi `use Illuminate\Support\Facades\Storage;` en haut du fichier, s'il n'y est pas.

```php
// En ligne, l'application renvoie elle-même les fichiers du disque public, à l'adresse /fichiers/...
// Elle cherche d'abord parmi les fichiers livrés avec le code (ceux du seeder), puis dans le bucket.
Route::get('fichiers/{path}', function (string $path) {
    abort_if(str_contains($path, '..'), 404);

    $shipped = Storage::build(['driver' => 'local', 'root' => storage_path('app/public')]);
    $disk = $shipped->exists($path) ? $shipped : Storage::disk('public');

    abort_unless($disk->exists($path), 404);

    return $disk->response($path, null, ['Cache-Control' => 'public, max-age=86400']);
})->where('path', '.*')->name('files.show');
```

## 4. `bootstrap/app.php`, première ligne de la fonction passée à `withMiddleware`

```php
        // L'hébergeur reçoit la visite en HTTPS et la transmet en HTTP : on lui fait confiance pour le dire.
        $middleware->trustProxies(at: '*');
```

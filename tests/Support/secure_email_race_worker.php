<?php

// A separate HTTP kernel and MySQL connection for CI-only race tests.
// Input is synthetic test data via stdin; output never contains URLs or tokens.
use App\Models\User;
use Illuminate\Contracts\Console\Kernel as ConsoleKernel;
use Illuminate\Contracts\Http\Kernel as HttpKernel;
use Illuminate\Http\Request;
use Illuminate\Mail\Transport\ArrayTransport;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;

require dirname(__DIR__, 2).'/vendor/autoload.php';
$app = require dirname(__DIR__, 2).'/bootstrap/app.php';
$app->make(ConsoleKernel::class)->bootstrap();

if (! $app->environment('testing')
    || config('mail.default') !== 'array'
    || config('database.default') !== 'mysql'
    || config('database.connections.mysql.host') !== '127.0.0.1'
    || config('database.connections.mysql.database') !== 'dynamic_test') {
    fwrite(STDERR, "Race worker refused non-CI environment.\n");
    exit(2);
}

Http::preventStrayRequests();
$transport = Mail::mailer()->getSymfonyTransport();
if (! $transport instanceof ArrayTransport) {
    exit(3);
}

try {
    $input = json_decode(stream_get_contents(STDIN), true, 512, JSON_THROW_ON_ERROR);
    $request = Request::create($input['url'], 'POST', $input['payload'], [], [], [
        'HTTP_ACCEPT' => 'application/json',
    ]);
    if (isset($input['user_id'])) {
        Auth::guard('web')->setUser(User::query()->findOrFail($input['user_id']));
        Auth::shouldUse('web');
    }

    echo 'READY '.DB::selectOne('SELECT CONNECTION_ID() AS id')->id.PHP_EOL;
    fflush(STDOUT);
    $kernel = $app->make(HttpKernel::class);
    $response = $kernel->handle($request);
    $kernel->terminate($request, $response);
    echo 'RESULT '.json_encode([
        'status' => $response->getStatusCode(),
        'mail_count' => $transport->messages()->count(),
    ], JSON_THROW_ON_ERROR).PHP_EOL;
} catch (Throwable $exception) {
    fwrite(STDERR, 'Race worker failed: '.$exception::class.PHP_EOL);
    exit(4);
}

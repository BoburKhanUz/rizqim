import 'dart:convert';
import 'dart:io';

/// P6-59: runs a console command of the stack's backend (`php artisan …`) with the stack's own environment, as its
/// scheduler would (the daily jobs the stack does not run on its own: the banquet payment reminders).
/// `scripts/pos-e2e.sh` sets `POS_E2E_BACKEND_DIR` and `POS_E2E_BACKEND_ENV_FILE` (one `KEY=value` per line).
Future<String> artisan(List<String> arguments) =>
    _php(<String>['artisan', ...arguments, '--no-interaction']);

/// Wave R: runs a PHP script of this package (`test/support/<name>`) from the stack's backend directory with the
/// stack's environment (the nightly owner report with the Telegram Bot API faked: `nightly_report.php`).
Future<String> phpScript(String name, List<String> arguments) => _php(<String>[
  '${Directory.current.path}/test/support/$name',
  ...arguments,
]);

String _need(String name) {
  final String? value = Platform.environment[name];
  if (value == null || value.isEmpty) {
    throw StateError('$name is not set: run the tests with scripts/pos-e2e.sh');
  }
  return value;
}

/// The stack's own environment, as `scripts/pos-e2e.sh` wrote it.
Map<String, String> _stackEnvironment() => <String, String>{
  for (final String line in File(
    _need('POS_E2E_BACKEND_ENV_FILE'),
  ).readAsLinesSync())
    if (line.contains('='))
      line.substring(0, line.indexOf('=')): line.substring(
        line.indexOf('=') + 1,
      ),
};

Future<String> _php(List<String> arguments) async {
  final ProcessResult result = await Process.run(
    'php',
    arguments,
    workingDirectory: _need('POS_E2E_BACKEND_DIR'),
    environment: _stackEnvironment(),
    stdoutEncoding: utf8,
    stderrEncoding: utf8,
  );
  if (result.exitCode != 0) {
    throw StateError(
      'php ${arguments.join(' ')} failed (${result.exitCode}): ${result.stderr}${result.stdout}',
    );
  }
  return result.stdout as String;
}

/// One more server of the stack's backend on a free port: the same code, database, cache and Reverb, with some
/// environment variables of its own. For a switch that exists only in the environment and must stay as it is for the
/// other files (`FISCAL_REFUSED_WAYS_OUT`). Its log is next to the stack's (`.run/backend-<name>.log`).
class BackendServer {
  BackendServer._(this._process, this._log, this.apiUrl);

  static Future<BackendServer> start(
    String name,
    Map<String, String> environment,
  ) async {
    final String public = '${_need('POS_E2E_BACKEND_DIR')}/public';
    final ServerSocket free = await ServerSocket.bind(
      InternetAddress.loopbackIPv4,
      0,
    );
    final int port = free.port;
    await free.close();
    final String url = 'http://127.0.0.1:$port';
    // What `php artisan serve` runs, without the parent process that would outlive a kill; one worker for the same
    // reason (the one till of such a scenario asks one thing at a time)
    final Process process = await Process.start(
      'php',
      <String>[
        '-S',
        '127.0.0.1:$port',
        '$public/../vendor/laravel/framework/src/Illuminate/Foundation/resources/server.php',
      ],
      workingDirectory: public,
      environment: <String, String>{
        ..._stackEnvironment()..remove('PHP_CLI_SERVER_WORKERS'),
        'APP_URL': url,
        ...environment,
      },
    );
    final File log = File(
      '${File(_need('POS_E2E_BACKEND_ENV_FILE')).parent.path}/backend-$name.log',
    );
    final IOSink sink = log.openWrite();
    final BackendServer server = BackendServer._(
      process,
      Future.wait(<Future<void>>[
        process.stdout.forEach(sink.add),
        process.stderr.forEach(sink.add),
      ]).whenComplete(sink.close),
      '$url/api',
    );
    final HttpClient http = HttpClient();
    try {
      final Stopwatch watch = Stopwatch()..start();
      while (true) {
        try {
          final HttpClientRequest ask = await http.getUrl(
            Uri.parse('$url/api/v1/health'),
          );
          final HttpClientResponse answer = await ask.close();
          await answer.drain<void>();
          if (answer.statusCode == 200) return server;
        } on IOException {
          // Not up yet
        }
        if (watch.elapsed > const Duration(seconds: 30)) {
          await server.stop();
          throw StateError(
            'the "$name" backend did not come up: ${log.readAsStringSync()}',
          );
        }
        await Future<void>.delayed(const Duration(milliseconds: 200));
      }
    } finally {
      http.close(force: true);
    }
  }

  final Process _process;
  final Future<void> _log;

  /// `http://127.0.0.1:<port>/api`.
  final String apiUrl;

  Future<void> stop() async {
    _process.kill();
    await _process.exitCode;
    await _log;
  }
}

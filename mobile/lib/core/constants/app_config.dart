abstract final class AppConfig {
  /// Base URL de la API.
  ///
  /// En el emulador Android, `10.0.2.2` apunta al host donde corre Docker.
  /// Para un dispositivo físico se pasa en tiempo de ejecución, por ejemplo:
  /// `--dart-define=API_BASE_URL=http://192.168.1.10:8010/api/v1`
  static const String apiBaseUrl = String.fromEnvironment(
    'API_BASE_URL',
    defaultValue: 'http://10.0.2.2:8010/api/v1',
  );
}

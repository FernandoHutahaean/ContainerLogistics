class AppConfig {
  AppConfig._();

  static const apiBaseUrl = String.fromEnvironment(
    'API_BASE_URL',
    defaultValue: String.fromEnvironment(
      'API_BASE',
      defaultValue:
          'http://10.50.95.129/container-logistics/backend-api/public/api',
    ),
  );

  static const storageBaseUrl = String.fromEnvironment(
    'STORAGE_BASE_URL',
    defaultValue: String.fromEnvironment(
      'STORAGE_BASE',
      defaultValue:
          'http://10.50.95.129/container-logistics/backend-api/public/storage',
    ),
  );

  static const reverbHost = String.fromEnvironment(
    'REVERB_HOST',
    defaultValue: '10.50.95.129',
  );

  static const reverbPort = int.fromEnvironment(
    'REVERB_PORT',
    defaultValue: 8081,
  );

  static const reverbScheme = String.fromEnvironment(
    'REVERB_SCHEME',
    defaultValue: 'http',
  );

  static const reverbAppKey = String.fromEnvironment(
    'REVERB_APP_KEY',
    defaultValue: 'mbq3pmds8btygmdnkjcx',
  );

  static Uri get reverbWebSocketUri {
    final wsScheme = reverbScheme == 'https' ? 'wss' : 'ws';
    return Uri(
      scheme: wsScheme,
      host: reverbHost,
      port: reverbPort,
      path: '/app/$reverbAppKey',
      queryParameters: const {
        'protocol': '7',
        'client': 'flutter-pjl',
        'version': '1.0.0',
        'flash': 'false',
      },
    );
  }
}

import 'package:container_driver/core/api/api_client.dart';
import 'package:container_driver/core/config/app_config.dart';
import 'package:flutter_test/flutter_test.dart';

void main() {
  test('uses configured LAN server defaults', () {
    expect(
      AppConfig.apiBaseUrl,
      'http://10.50.95.129/container-logistics/backend-api/public/api',
    );
    expect(
      AppConfig.storageBaseUrl,
      'http://10.50.95.129/container-logistics/backend-api/public/storage',
    );
    expect(AppConfig.reverbHost, '10.50.95.129');
    expect(AppConfig.reverbPort, 8081);
    expect(AppConfig.reverbAppKey, 'mbq3pmds8btygmdnkjcx');
    expect(
      AppConfig.reverbWebSocketUri.toString(),
      startsWith('ws://10.50.95.129:8081/app/mbq3pmds8btygmdnkjcx'),
    );
  });

  test('resolves absolute server photo URL to configured storage host', () {
    final client = ApiClient(
      baseUrl:
          'http://10.50.95.129/container-logistics/backend-api/public/api',
      storageBaseUrl:
          'http://10.50.95.129/container-logistics/backend-api/public/storage',
    );

    expect(
      client.resolveStorageUrl(
        'http://localhost/container-logistics/backend-api/public/storage/drivers/photo.jpg',
      ),
      'http://10.50.95.129/container-logistics/backend-api/public/storage/drivers/photo.jpg',
    );
  });
}

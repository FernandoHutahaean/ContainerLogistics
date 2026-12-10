import 'dart:convert';

import 'package:flutter/foundation.dart';
import 'package:flutter_secure_storage/flutter_secure_storage.dart';
import 'package:shared_preferences/shared_preferences.dart';

import '../api/api_client.dart';

class DriverAccount {
  const DriverAccount({
    required this.id,
    this.driverId = 0,
    required this.name,
    this.email = '',
    this.phone = '',
    this.licenseNumber = '',
    this.licenseExpiresAt = '',
    this.address = '',
    this.taskStatus = 'standby',
    this.profilePhotoUrl,
  });

  final int id;
  final int driverId;
  final String name;
  final String email;
  final String phone;
  final String licenseNumber;
  final String licenseExpiresAt;
  final String address;
  final String taskStatus;
  final String? profilePhotoUrl;

  factory DriverAccount.fromJson(Map<String, dynamic> json) {
    final driver = json['driver'] is Map
        ? Map<String, dynamic>.from(json['driver'] as Map)
        : const <String, dynamic>{};
    return DriverAccount(
      id: int.tryParse('${json['id'] ?? 0}') ?? 0,
      driverId: int.tryParse('${driver['id'] ?? 0}') ?? 0,
      name: '${json['name'] ?? ''}',
      email: '${json['email'] ?? ''}',
      phone: '${json['no_hp'] ?? ''}',
      licenseNumber: '${driver['nomor_sim'] ?? ''}',
      licenseExpiresAt: '${driver['masa_berlaku_sim'] ?? ''}',
      address: '${driver['alamat'] ?? ''}',
      taskStatus: '${driver['status_tugas'] ?? 'standby'}',
      profilePhotoUrl: driver['foto_profil'] as String?,
    );
  }

  Map<String, dynamic> toJson() => {
    'id': id,
    'name': name,
    'email': email,
    'no_hp': phone,
    'driver': {
      'id': driverId,
      'nomor_sim': licenseNumber,
      'masa_berlaku_sim': licenseExpiresAt,
      'alamat': address,
      'status_tugas': taskStatus,
      'foto_profil': profilePhotoUrl,
    },
  };
}

class SessionController extends ChangeNotifier {
  SessionController(this.api) {
    api.onUnauthorized = signOutLocal;
  }

  static const _cachedAccountKey = 'verified_driver_account';
  static const _storage = FlutterSecureStorage();
  final ApiClient api;
  DriverAccount? account;
  bool loading = true;
  bool offline = false;

  bool get signedIn => account != null && api.token != null;

  Future<void> bootstrap() async {
    await api.restoreToken();
    if (api.token == null) {
      loading = false;
      notifyListeners();
      return;
    }
    try {
      await refreshProfile();
    } on ApiFailure catch (error) {
      if (error.status == 401 || error.status == 403) {
        await signOutLocal();
      } else {
        final cached = await _storage.read(key: _cachedAccountKey);
        if (cached != null) {
          account = DriverAccount.fromJson(
            jsonDecode(cached) as Map<String, dynamic>,
          );
          offline = true;
        }
      }
    } finally {
      loading = false;
      notifyListeners();
    }
  }

  Future<void> login(String email, String password) async {
    final response = await api.postJson('/driver/login', {
      'email': email.trim(),
      'password': password,
      'device_name': 'pjl-driver-mobile',
    });
    final data = Map<String, dynamic>.from(response['data'] as Map);
    final user = Map<String, dynamic>.from(data['user'] as Map);
    if (user['role'] != 'supir')
      throw const ApiFailure(403, 'DRIVER_ONLY', 'Akun ini bukan akun supir.');
    await api.saveToken('${data['token']}');
    await refreshProfile();
  }

  Future<Map<String, dynamic>> register({
    required String name,
    required String email,
    required String phone,
    required String password,
    String? licenseNumber,
  }) => api.postJson('/driver/register', {
    'name': name.trim(),
    'email': email.trim(),
    'no_hp': phone.trim(),
    if (licenseNumber != null && licenseNumber.trim().isNotEmpty)
      'nomor_sim': licenseNumber.trim(),
    'password': password,
    'password_confirmation': password,
  });

  Future<void> requestPasswordReset(String email) async {
    await api.postJson('/driver/forgot-password', {'email': email.trim()});
  }

  Future<void> resetPassword({
    required String email,
    required String token,
    required String password,
  }) async {
    await api.postJson('/driver/reset-password', {
      'email': email.trim(),
      'token': token.trim(),
      'password': password,
      'password_confirmation': password,
    });
  }

  Future<void> refreshProfile() async {
    final response = await api.getJson('/driver/profile');
    final data = Map<String, dynamic>.from(response['data'] as Map);
    final driver = data['driver'];
    if (data['role'] != 'supir' || driver == null) {
      await signOutLocal();
      throw const ApiFailure(
        403,
        'DRIVER_ONLY',
        'Akun supir tidak tersedia. Hubungi administrator.',
      );
    }
    final parsedDriver = Map<String, dynamic>.from(driver as Map);
    final photo = parsedDriver['foto_profil'] as String?;
    if (photo != null)
      parsedDriver['foto_profil'] = api.resolveStorageUrl(photo);
    account = DriverAccount.fromJson({...data, 'driver': parsedDriver});
    offline = false;
    await _storage.write(
      key: _cachedAccountKey,
      value: jsonEncode(account!.toJson()),
    );
    notifyListeners();
  }

  Future<void> logout() async {
    try {
      await api.postJson('/driver/logout', const {});
    } on ApiFailure catch (error) {
      if (error.status != 0 && error.status != 401) rethrow;
    }
    await signOutLocal();
  }

  Future<void> signOutLocal() async {
    final ownerId = account?.id;
    account = null;
    offline = false;
    await api.clearToken();
    await _storage.delete(key: _cachedAccountKey);
    if (ownerId != null) {
      final preferences = await SharedPreferences.getInstance();
      for (final key in preferences.getKeys().where(
        (key) => key.startsWith('driver_orders_${ownerId}_'),
      )) {
        await preferences.remove(key);
      }
    }
    notifyListeners();
  }
}

import 'dart:async';

import 'package:dio/dio.dart';
import 'package:flutter_secure_storage/flutter_secure_storage.dart';

import '../config/app_config.dart';

class ApiFailure implements Exception {
  const ApiFailure(
    this.status,
    this.code,
    this.message, {
    this.errors = const {},
  });

  final int status;
  final String code;
  final String message;
  final Map<String, dynamic> errors;

  bool get isRetryable =>
      status == 0 || status == 408 || status == 429 || status >= 500;

  @override
  String toString() => message;
}

class ApiClient {
  ApiClient({String? baseUrl, String? storageBaseUrl, Dio? dio})
    : baseUrl = (baseUrl ?? AppConfig.apiBaseUrl).replaceFirst(
        RegExp(r'/$'),
        '',
      ),
      storageBaseUrl = (storageBaseUrl ?? AppConfig.storageBaseUrl)
          .replaceFirst(RegExp(r'/$'), ''),
      _dio =
          dio ??
          Dio(
            BaseOptions(
              connectTimeout: const Duration(seconds: 15),
              receiveTimeout: const Duration(seconds: 30),
              sendTimeout: const Duration(seconds: 45),
              headers: const {'Accept': 'application/json'},
            ),
          ) {
    _dio.interceptors.add(
      InterceptorsWrapper(
        onRequest: (options, handler) {
          if (_token != null)
            options.headers['Authorization'] = 'Bearer $_token';
          options.headers['Accept'] = 'application/json';
          handler.next(options);
        },
        onError: (error, handler) {
          if (error.response?.statusCode == 401)
            unawaited(onUnauthorized?.call());
          handler.next(error);
        },
      ),
    );
  }

  static const _tokenKey = 'driver_access_token';
  static const secureStorage = FlutterSecureStorage();

  final String baseUrl;
  final String storageBaseUrl;
  final Dio _dio;
  String? _token;
  Future<void> Function()? onUnauthorized;

  String? get token => _token;

  String resolveUrl(String path) => resolveStorageUrl(path);

  String resolveApplicationUrl(String path) {
    final value = Uri.parse(path);
    if (value.hasScheme) return path;
    final applicationBase = baseUrl.replaceFirst(RegExp(r'/api/?$'), '');
    return Uri.parse('$applicationBase/').resolve(path.replaceFirst(RegExp(r'^/+'), '')).toString();
  }

  String resolveStorageUrl(String path) {
    final parsed = Uri.parse(path);
    final storageIndex = parsed.path.indexOf('/storage/');
    final relativePath = storageIndex >= 0
        ? parsed.path.substring(storageIndex + '/storage/'.length)
        : parsed.path.replaceFirst(RegExp(r'^/+'), '');
    if (parsed.hasScheme && storageIndex < 0) return path;
    return Uri.parse('$storageBaseUrl/').resolve(relativePath).toString();
  }

  Future<void> restoreToken() async =>
      _token = await secureStorage.read(key: _tokenKey);

  Future<void> saveToken(String token) async {
    _token = token;
    await secureStorage.write(key: _tokenKey, value: token);
  }

  Future<void> clearToken() async {
    _token = null;
    await secureStorage.delete(key: _tokenKey);
  }

  Future<Map<String, dynamic>> getJson(String path) => _request('GET', path);

  Future<Map<String, dynamic>> postJson(
    String path,
    Map<String, dynamic> body, {
    String? idempotencyKey,
  }) => _request('POST', path, body: body, idempotencyKey: idempotencyKey);

  Future<Map<String, dynamic>> uploadFile(
    String path,
    String filePath,
    Map<String, String> fields, {
    required String idempotencyKey,
    String fileField = 'photo',
  }) async {
    try {
      final form = FormData.fromMap({
        ...fields,
        fileField: await MultipartFile.fromFile(filePath),
      });
      final response = await _dio.postUri<Map<String, dynamic>>(
        _uri(path),
        data: form,
        options: Options(headers: {'Idempotency-Key': idempotencyKey}),
      );
      return _map(response.data);
    } on DioException catch (error) {
      throw _failure(error);
    }
  }

  Future<Map<String, dynamic>> _request(
    String method,
    String path, {
    Map<String, dynamic>? body,
    String? idempotencyKey,
  }) async {
    try {
      final response = await _dio.requestUri<Map<String, dynamic>>(
        _uri(path),
        data: body,
        options: Options(
          method: method,
          headers: {
            if (body != null) 'Content-Type': 'application/json',
            if (idempotencyKey != null) 'Idempotency-Key': idempotencyKey,
          },
        ),
      );
      return _map(response.data);
    } on DioException catch (error) {
      throw _failure(error);
    }
  }

  Uri _uri(String path) =>
      Uri.parse('$baseUrl/${path.replaceFirst(RegExp(r'^/+'), '')}');

  ApiFailure _failure(DioException error) {
    final status = error.response?.statusCode ?? 0;
    final payload = _map(error.response?.data);
    final rawErrors = payload['errors'];
    final errors = rawErrors is Map
        ? Map<String, dynamic>.from(rawErrors)
        : const <String, dynamic>{};
    final message =
        payload['message']?.toString() ??
        switch (error.type) {
          DioExceptionType.connectionTimeout ||
          DioExceptionType.sendTimeout ||
          DioExceptionType.receiveTimeout =>
            'Koneksi melewati batas waktu. Coba lagi.',
          DioExceptionType.connectionError =>
            'Tidak dapat menghubungi server. Periksa jaringan Anda.',
          _ => 'Permintaan gagal. Coba lagi.',
        };
    return ApiFailure(
      status,
      payload['status']?.toString() ??
          payload['code']?.toString() ??
          'REQUEST_FAILED',
      message,
      errors: errors,
    );
  }

  Map<String, dynamic> _map(Object? value) => value is Map
      ? Map<String, dynamic>.from(value)
      : const <String, dynamic>{};
}

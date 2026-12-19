import 'dart:async';
import 'dart:convert';
import 'dart:io';
import 'dart:typed_data';

import 'package:http/http.dart' as http;

import '../../config.dart';
import '../storage/secure_storage.dart';
import 'api_exception.dart';

/// Thin JSON client for the Best Clinic System API.
///
/// Security notes: the bearer token lives in [SecureStorage]; nothing in this
/// class ever prints request/response bodies, headers or the token.
class ApiClient {
  ApiClient({
    required this._storage,
    http.Client? httpClient,
    this.onUnauthorized,
  }) : _http = httpClient ?? http.Client();

  static const _timeout = Duration(seconds: 30);

  final SecureStorage _storage;
  final http.Client _http;

  /// Called after a 401 on an authenticated request (token already cleared).
  final Future<void> Function()? onUnauthorized;

  String? _token;

  /// Optional tenant override sent as `X-Clinic-Id` (used by super admins).
  int? clinicId;

  bool get hasToken => _token != null && _token!.isNotEmpty;

  Future<void> loadToken() async {
    _token = await _storage.readToken();
  }

  Future<void> setToken(String token) async {
    _token = token;
    await _storage.writeToken(token);
  }

  Future<void> clearToken() async {
    _token = null;
    clinicId = null;
    await _storage.clear();
  }

  Uri _uri(String path, [Map<String, dynamic>? query]) {
    final params = <String, String>{};
    query?.forEach((key, value) {
      if (value != null && value.toString().isNotEmpty) {
        params[key] = value.toString();
      }
    });
    final uri = Uri.parse('${AppConfig.apiBaseUrl}${AppConfig.apiPrefix}$path');
    return params.isEmpty ? uri : uri.replace(queryParameters: params);
  }

  Map<String, String> _headers({bool json = false, String accept = 'application/json'}) {
    return {
      'Accept': accept,
      if (json) 'Content-Type': 'application/json',
      if (hasToken) 'Authorization': 'Bearer $_token',
      if (clinicId != null) 'X-Clinic-Id': '$clinicId',
    };
  }

  Future<Map<String, dynamic>> get(String path, {Map<String, dynamic>? query}) async {
    final response = await _send(() => _http.get(_uri(path, query), headers: _headers()));
    return _decode(response);
  }

  Future<Map<String, dynamic>> post(String path, [Map<String, dynamic>? body]) async {
    final response = await _send(
      () => _http.post(_uri(path), headers: _headers(json: true), body: jsonEncode(body ?? {})),
    );
    return _decode(response);
  }

  Future<Map<String, dynamic>> put(String path, [Map<String, dynamic>? body]) async {
    final response = await _send(
      () => _http.put(_uri(path), headers: _headers(json: true), body: jsonEncode(body ?? {})),
    );
    return _decode(response);
  }

  Future<Map<String, dynamic>> patch(String path, [Map<String, dynamic>? body]) async {
    final response = await _send(
      () => _http.patch(_uri(path), headers: _headers(json: true), body: jsonEncode(body ?? {})),
    );
    return _decode(response);
  }

  Future<Map<String, dynamic>> delete(String path, {Map<String, dynamic>? body}) async {
    final response = await _send(
      () => _http.delete(_uri(path), headers: _headers(json: true), body: jsonEncode(body ?? {})),
    );
    return _decode(response);
  }

  /// Downloads a binary resource (e.g. a prescription PDF).
  Future<Uint8List> getBytes(String path, {Map<String, dynamic>? query}) async {
    final response = await _send(
      () => _http.get(_uri(path, query), headers: _headers(accept: 'application/pdf, application/json')),
    );
    if (response.statusCode >= 200 && response.statusCode < 300) {
      return response.bodyBytes;
    }
    throw _errorFrom(response);
  }

  Future<http.Response> _send(Future<http.Response> Function() request) async {
    final http.Response response;
    try {
      response = await request().timeout(_timeout);
    } on TimeoutException {
      throw const ApiException.network('The server took too long to respond.');
    } on SocketException {
      throw const ApiException.network();
    } on http.ClientException {
      throw const ApiException.network();
    } on HandshakeException {
      throw const ApiException.network('Secure connection failed.');
    }

    if (response.statusCode == 401 && hasToken) {
      await clearToken();
      await onUnauthorized?.call();
    }

    return response;
  }

  Map<String, dynamic> _decode(http.Response response) {
    if (response.statusCode >= 200 && response.statusCode < 300) {
      if (response.body.isEmpty) {
        return <String, dynamic>{};
      }
      try {
        final raw = jsonDecode(response.body);
        return raw is Map<String, dynamic> ? raw : <String, dynamic>{'data': raw};
      } on FormatException {
        throw const ApiException('Unexpected response from the server.');
      }
    }
    throw _errorFrom(response);
  }

  ApiException _errorFrom(http.Response response) {
    Map<String, dynamic>? body;
    try {
      final raw = jsonDecode(utf8.decode(response.bodyBytes));
      if (raw is Map<String, dynamic>) {
        body = raw;
      }
    } catch (_) {
      body = null;
    }

    final status = response.statusCode;
    final serverMessage = body?['message']?.toString();
    final fallback = switch (status) {
      401 => 'Your session has expired. Please sign in again.',
      403 => 'You do not have permission to do that.',
      404 => 'The requested item was not found.',
      422 => 'Please check the highlighted fields.',
      429 => 'Too many requests. Please wait a moment.',
      >= 500 => 'The server had a problem. Please try again later.',
      _ => 'Request failed ($status).',
    };

    return ApiException(
      (serverMessage != null && serverMessage.isNotEmpty && status < 500) ? serverMessage : fallback,
      statusCode: status,
      errors: body?['errors'] is Map<String, dynamic> ? body!['errors'] as Map<String, dynamic> : null,
    );
  }
}

import 'dart:convert';
import 'dart:math';

import 'package:http/http.dart' as http;

class ApiException implements Exception {
  const ApiException({
    required this.code,
    required this.message,
    required this.statusCode,
    this.requestId,
  });

  final String code;
  final String message;
  final int statusCode;
  final String? requestId;

  bool get isUnauthorized => statusCode == 401;
  bool get isForbidden => statusCode == 403;

  @override
  String toString() => 'ApiException($statusCode, $code): $message';
}

class ApiClient {
  ApiClient({http.Client? httpClient}) : _client = httpClient ?? http.Client();

  final http.Client _client;
  static final Random _random = Random();

  String _generateRequestId() {
    final ts = DateTime.now().microsecondsSinceEpoch.toRadixString(16);
    final rand = _random.nextInt(0xFFFFFF).toRadixString(16).padLeft(6, '0');
    return 'mob-$ts-$rand';
  }

  Future<Map<String, dynamic>> get(
    String origin,
    String path, {
    String? token,
    Map<String, String>? queryParameters,
  }) {
    return _send('GET', origin, path, token: token, queryParameters: queryParameters);
  }

  Future<Map<String, dynamic>> post(
    String origin,
    String path, {
    String? token,
    Map<String, dynamic>? body,
  }) {
    return _send('POST', origin, path, token: token, body: body);
  }

  Future<Map<String, dynamic>> delete(
    String origin,
    String path, {
    String? token,
  }) {
    return _send('DELETE', origin, path, token: token);
  }

  Future<Map<String, dynamic>> _send(
    String method,
    String origin,
    String path, {
    String? token,
    Map<String, String>? queryParameters,
    Map<String, dynamic>? body,
  }) async {
    final baseUri = Uri.parse(origin);
    final uri = Uri(
      scheme: baseUri.scheme,
      host: baseUri.host,
      port: baseUri.hasPort ? baseUri.port : null,
      path: '${baseUri.path}/api/v1$path'.replaceAll('//', '/'),
      queryParameters: queryParameters?.isEmpty ?? true ? null : queryParameters,
    );

    final request = http.Request(method, uri)
      ..followRedirects = false // Reject cross-origin authentication redirects
      ..headers['Accept'] = 'application/json'
      ..headers['Content-Type'] = 'application/json'
      ..headers['X-Request-Id'] = _generateRequestId();

    if (token != null && token.isNotEmpty) {
      request.headers['Authorization'] = 'Bearer $token';
    }

    if (body != null) {
      request.body = jsonEncode(body);
    }

    final streamed = await _client.send(request);
    final response = await http.Response.fromStream(streamed);

    if (response.statusCode >= 300 && response.statusCode < 400) {
      throw ApiException(
        code: 'REDIRECT_BLOCKED',
        message: 'Unexpected redirect from server.',
        statusCode: response.statusCode,
        requestId: response.headers['x-request-id'],
      );
    }

    Map<String, dynamic> decoded = <String, dynamic>{};
    if (response.body.isNotEmpty) {
      try {
        final parsed = jsonDecode(response.body);
        if (parsed is Map<String, dynamic>) {
          decoded = parsed;
        }
      } on FormatException {
        if (response.statusCode < 400) {
          throw ApiException(
            code: 'INVALID_RESPONSE',
            message: 'Server returned non-JSON response (${response.statusCode}).',
            statusCode: response.statusCode,
            requestId: response.headers['x-request-id'],
          );
        }
      }
    }

    if (response.statusCode >= 400) {
      final err = decoded['error'] as Map<String, dynamic>?;
      throw ApiException(
        code: (err?['code'] as String?) ?? 'HTTP_${response.statusCode}',
        message: (err?['message'] as String?) ??
            (decoded['message'] as String?) ??
            'Request failed',
        statusCode: response.statusCode,
        requestId: (err?['request_id'] as String?) ?? response.headers['x-request-id'],
      );
    }

    return decoded;
  }
}

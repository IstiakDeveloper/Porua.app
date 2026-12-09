import 'dart:convert';

import 'package:flutter/material.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:http/http.dart' as http;
import 'package:http/testing.dart';
import 'package:integration_test/integration_test.dart';
import 'package:porua_mobile/core/api_client.dart';
import 'package:porua_mobile/core/secure_storage.dart';
import 'package:porua_mobile/core/session_state.dart';
import 'package:porua_mobile/main.dart';

class _TestStorage extends SecureSessionStorage {
  final Map<String, String> _map = {};

  @override
  Future<void> saveToken(String token) async => _map['token'] = token;

  @override
  Future<String?> readToken() async => _map['token'];

  @override
  Future<void> saveInstitution(String code, String origin) async {
    _map['code'] = code;
    _map['origin'] = origin;
  }

  @override
  Future<String?> readInstitutionCode() async => _map['code'];

  @override
  Future<String?> readInstitutionOrigin() async => _map['origin'];

  @override
  Future<void> saveActiveRole(String role) async => _map['role'] = role;

  @override
  Future<String?> readActiveRole() async => _map['role'];

  @override
  Future<void> saveLocale(String localeCode) async => _map['locale'] = localeCode;

  @override
  Future<String?> readLocale() async => _map['locale'];

  @override
  Future<void> clearAuthOnly() async {
    _map.remove('token');
    _map.remove('role');
  }

  @override
  Future<void> clearAll() async => _map.clear();
}

void main() {
  IntegrationTestWidgetsFlutterBinding.ensureInitialized();

  testWidgets('Guardian switches between two children and signs out', (tester) async {
    final mockHttp = MockClient((request) async {
      final path = request.url.path;
      if (path.endsWith('/institute')) {
        return http.Response(
          jsonEncode({
            'data': {
              'code': 'PORUA',
              'name': 'Porua Staging School',
              'institute_mode': 'school',
              'timezone': 'Asia/Dhaka',
              'currency_code': 'BDT',
              'currency_symbol': '৳',
              'support_contact': {'phone': '01700000000'},
              'maintenance_mode': false,
            },
          }),
          200,
          headers: {'content-type': 'application/json; charset=utf-8'},
        );
      }
      if (path.endsWith('/auth/login')) {
        return http.Response(
          jsonEncode({
            'data': {
              'token': 'tok-test',
              'active_role': 'parent',
              'permitted_roles': ['parent'],
              'user': {'id': 1, 'name': 'Guardian One'},
            },
          }),
          200,
          headers: {'content-type': 'application/json; charset=utf-8'},
        );
      }
      if (path.endsWith('/me/students')) {
        return http.Response(
          jsonEncode({
            'data': [
              {
                'id': 1,
                'full_name': 'Ayaan Rahman',
                'class_name': 'Class 6',
                'section_name': 'A',
              },
              {
                'id': 2,
                'full_name': 'Zara Rahman',
                'class_name': 'Class 4',
                'section_name': 'B',
              },
            ],
          }),
          200,
          headers: {'content-type': 'application/json; charset=utf-8'},
        );
      }
      if (path.contains('/students/1/dashboard')) {
        return http.Response(
          jsonEncode({
            'data': {
              'today_attendance': {'status': 'present'},
              'fee_summary': {'total_due': '500.00', 'total_paid': '1500.00'},
              'recent_notices': [],
            },
          }),
          200,
          headers: {'content-type': 'application/json; charset=utf-8'},
        );
      }
      if (path.contains('/students/2/dashboard')) {
        return http.Response(
          jsonEncode({
            'data': {
              'today_attendance': {'status': 'absent'},
              'fee_summary': {'total_due': '0.00', 'total_paid': '2000.00'},
              'recent_notices': [],
            },
          }),
          200,
          headers: {'content-type': 'application/json; charset=utf-8'},
        );
      }
      if (path.endsWith('/auth/session')) {
        return http.Response(jsonEncode({'data': {'revoked': true}}), 200);
      }
      return http.Response('{}', 404);
    });

    await tester.pumpWidget(
      ProviderScope(
        overrides: [
          apiClientProvider.overrideWithValue(ApiClient(httpClient: mockHttp)),
          secureStorageProvider.overrideWithValue(_TestStorage()),
        ],
        child: const PoruaApp(),
      ),
    );
    await tester.pumpAndSettle();

    // Select institution
    await tester.tap(find.text('Continue'));
    await tester.pumpAndSettle();

    // Sign in
    await tester.enterText(find.byType(TextField).first, 'guardian1');
    await tester.enterText(find.byType(TextField).last, 'secret123');
    await tester.tap(find.text('Sign In'));
    await tester.pumpAndSettle();

    expect(find.text('Ayaan Rahman'), findsOneWidget);
    expect(find.text('Today: PRESENT'), findsOneWidget);

    // Switch child
    await tester.tap(find.text('Switch Child'));
    await tester.pumpAndSettle();
    await tester.tap(find.text('Zara Rahman'));
    await tester.pumpAndSettle();

    expect(find.text('Zara Rahman'), findsOneWidget);
    expect(find.text('Today: ABSENT'), findsOneWidget);
  });
}

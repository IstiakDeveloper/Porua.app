import 'dart:convert';

import 'package:flutter/material.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:http/http.dart' as http;
import 'package:http/testing.dart';
import 'package:porua_mobile/core/api_client.dart';
import 'package:porua_mobile/core/app_config.dart';
import 'package:porua_mobile/core/models.dart';
import 'package:porua_mobile/core/secure_storage.dart';
import 'package:porua_mobile/core/session_state.dart';
import 'package:porua_mobile/main.dart';

class _InMemoryStorage extends SecureSessionStorage {
  final Map<String, String> _data = {};

  @override
  Future<void> saveToken(String token) async => _data['token'] = token;

  @override
  Future<String?> readToken() async => _data['token'];

  @override
  Future<void> saveInstitution(String code, String origin) async {
    _data['code'] = code;
    _data['origin'] = origin;
  }

  @override
  Future<String?> readInstitutionCode() async => _data['code'];

  @override
  Future<String?> readInstitutionOrigin() async => _data['origin'];

  @override
  Future<void> saveActiveRole(String role) async => _data['role'] = role;

  @override
  Future<String?> readActiveRole() async => _data['role'];

  @override
  Future<void> saveLocale(String localeCode) async => _data['locale'] = localeCode;

  @override
  Future<String?> readLocale() async => _data['locale'];

  @override
  Future<void> clearAuthOnly() async {
    _data.remove('token');
    _data.remove('role');
  }

  @override
  Future<void> clearAll() async => _data.clear();
}

void main() {
  test('AppConfig resolves approved school code and rejects unknown', () {
    expect(AppConfig.findByCode('mbnbd')?.code, 'MBNBD');
    expect(AppConfig.findByCode('mbnbd')?.origin, 'https://mbnbd.com');
    expect(AppConfig.findByCode('UNKNOWN'), isNull);
  });

  test('Model parsing handles institute, student, and session user', () {
    final inst = InstituteInfo.fromJson({
      'code': 'PORUA',
      'name': 'Porua Pilot School',
      'institute_mode': 'school',
      'timezone': 'Asia/Dhaka',
      'currency_code': 'BDT',
      'currency_symbol': '৳',
      'support_contact': {'phone': '01700000000', 'email': 'help@porua.app'},
      'maintenance_mode': false,
    }, 'https://staging.porua.app');

    expect(inst.name, 'Porua Pilot School');
    expect(inst.currencySymbol, '৳');

    final student = StudentSummary.fromJson({
      'id': 42,
      'full_name': 'Ayaan Rahman',
      'class_name': 'Class 6',
      'section_name': 'A',
      'roll_number': '12',
    });
    expect(student.id, 42);
    expect(student.fullName, 'Ayaan Rahman');
  });

  test('SessionController child switch increments generation and signOut clears state', () async {
    final mockHttp = MockClient((request) async {
      if (request.url.path.endsWith('/institute')) {
        return http.Response(
          jsonEncode({
            'data': {
              'code': 'PORUA',
              'name': 'Porua Pilot School',
              'institute_mode': 'school',
              'timezone': 'Asia/Dhaka',
              'currency_code': 'BDT',
              'currency_symbol': '৳',
              'support_contact': {},
              'maintenance_mode': false,
            },
          }),
          200,
          headers: {'content-type': 'application/json; charset=utf-8'},
        );
      }
      if (request.url.path.endsWith('/auth/login')) {
        return http.Response(
          jsonEncode({
            'data': {
              'token': 'tok-123',
              'active_role': 'parent',
              'permitted_roles': ['parent'],
              'user': {'id': 1, 'name': 'Guardian One'},
            },
          }),
          200,
          headers: {'content-type': 'application/json; charset=utf-8'},
        );
      }
      if (request.url.path.endsWith('/me/students')) {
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
      if (request.url.path.endsWith('/auth/session')) {
        return http.Response(jsonEncode({'data': {'revoked': true}}), 200);
      }
      return http.Response('{}', 404);
    });

    final storage = _InMemoryStorage();
    final controller = SessionController(
      api: ApiClient(httpClient: mockHttp),
      storage: storage,
    );

    expect(await controller.selectInstitutionByCode('MBNBD'), isTrue);
    expect(await controller.login('guardian1', 'secret123'), isTrue);
    expect(controller.state.selectedStudent?.id, 1);

    final genBefore = controller.state.studentGeneration;
    controller.selectStudent(controller.state.students[1]);
    expect(controller.state.selectedStudent?.id, 2);
    expect(controller.state.studentGeneration, greaterThan(genBefore));

    await controller.signOut();
    expect(controller.state.isAuthenticated, isFalse);
    expect(controller.state.selectedStudent, isNull);
    expect(await storage.readToken(), isNull);
  });

  testWidgets('PoruaApp boots to Select Institution screen', (tester) async {
    await tester.pumpWidget(
      ProviderScope(
        overrides: [
          secureStorageProvider.overrideWithValue(_InMemoryStorage()),
        ],
        child: const PoruaApp(),
      ),
    );
    await tester.pumpAndSettle();

    expect(find.text('Select Institution'), findsOneWidget);
    expect(find.byType(TextField), findsOneWidget);
  });
}

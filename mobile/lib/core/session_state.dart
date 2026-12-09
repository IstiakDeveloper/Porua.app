// ignore_for_file: prefer_initializing_formals

import 'package:flutter/material.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';

import 'api_client.dart';
import 'app_config.dart';
import 'models.dart';
import 'secure_storage.dart';

class SessionState {
  const SessionState({
    this.initialized = false,
    this.isLoading = false,
    this.isOffline = false,
    this.institute,
    this.token,
    this.user,
    this.students = const [],
    this.selectedStudent,
    this.studentGeneration = 0,
    this.locale = const Locale('en'),
    this.themeMode = ThemeMode.system,
    this.errorMessage,
  });

  final bool initialized;
  final bool isLoading;
  final bool isOffline;
  final InstituteInfo? institute;
  final String? token;
  final SessionUser? user;
  final List<StudentSummary> students;
  final StudentSummary? selectedStudent;
  final int studentGeneration;
  final Locale locale;
  final ThemeMode themeMode;
  final String? errorMessage;

  bool get hasInstitution => institute != null;
  bool get isAuthenticated => token != null && user != null;

  SessionState copyWith({
    bool? initialized,
    bool? isLoading,
    bool? isOffline,
    InstituteInfo? institute,
    bool clearInstitute = false,
    String? token,
    bool clearToken = false,
    SessionUser? user,
    bool clearUser = false,
    List<StudentSummary>? students,
    StudentSummary? selectedStudent,
    bool clearSelectedStudent = false,
    int? studentGeneration,
    Locale? locale,
    ThemeMode? themeMode,
    String? errorMessage,
    bool clearError = false,
  }) {
    return SessionState(
      initialized: initialized ?? this.initialized,
      isLoading: isLoading ?? this.isLoading,
      isOffline: isOffline ?? this.isOffline,
      institute: clearInstitute ? null : (institute ?? this.institute),
      token: clearToken ? null : (token ?? this.token),
      user: clearUser ? null : (user ?? this.user),
      students: students ?? this.students,
      selectedStudent:
          clearSelectedStudent ? null : (selectedStudent ?? this.selectedStudent),
      studentGeneration: studentGeneration ?? this.studentGeneration,
      locale: locale ?? this.locale,
      themeMode: themeMode ?? this.themeMode,
      errorMessage: clearError ? null : (errorMessage ?? this.errorMessage),
    );
  }
}

final apiClientProvider = Provider<ApiClient>((ref) => ApiClient());

final secureStorageProvider =
    Provider<SecureSessionStorage>((ref) => SecureSessionStorage());

final sessionProvider =
    StateNotifierProvider<SessionController, SessionState>((ref) {
  return SessionController(
    api: ref.watch(apiClientProvider),
    storage: ref.watch(secureStorageProvider),
  );
});

class SessionController extends StateNotifier<SessionState> {
  SessionController({
    required ApiClient api,
    required SecureSessionStorage storage,
  })  : _api = api,
        _storage = storage,
        super(const SessionState());

  final ApiClient _api;
  final SecureSessionStorage _storage;

  Future<void> bootstrap() async {
    if (state.initialized) return;

    final savedLocale = await _storage.readLocale();
    final locale = savedLocale == 'bn' ? const Locale('bn') : const Locale('en');

    final origin = await _storage.readInstitutionOrigin();
    final token = await _storage.readToken();

    if (origin == null || origin.isEmpty) {
      state = state.copyWith(initialized: true, locale: locale);
      return;
    }

    try {
      final instRes = await _api.get(origin, '/institute');
      final inst = InstituteInfo.fromJson(
        instRes['data'] as Map<String, dynamic>,
        origin,
      );

      if (token == null || token.isEmpty) {
        state = state.copyWith(
          initialized: true,
          institute: inst,
          locale: locale,
          isOffline: false,
        );
        return;
      }

      final meRes = await _api.get(origin, '/me', token: token);
      final user = SessionUser.fromJson(meRes['data'] as Map<String, dynamic>);
      final studentsRes = await _api.get(origin, '/me/students', token: token);
      final students = ((studentsRes['data'] as List<dynamic>?) ?? [])
          .map((e) => StudentSummary.fromJson(e as Map<String, dynamic>))
          .toList();

      state = state.copyWith(
        initialized: true,
        institute: inst,
        token: token,
        user: user,
        students: students,
        selectedStudent: students.isNotEmpty ? students.first : null,
        locale: locale,
        isOffline: false,
      );
    } on ApiException catch (e) {
      if (e.isUnauthorized || e.isForbidden) {
        await _storage.clearAuthOnly();
        state = state.copyWith(
          initialized: true,
          clearToken: true,
          clearUser: true,
          students: const [],
          clearSelectedStudent: true,
          locale: locale,
        );
      } else {
        state = state.copyWith(
          initialized: true,
          isOffline: true,
          locale: locale,
          errorMessage: e.message,
        );
      }
    } catch (_) {
      state = state.copyWith(
        initialized: true,
        isOffline: true,
        locale: locale,
      );
    }
  }

  Future<bool> selectInstitutionByCode(String code) async {
    final preset = AppConfig.findByCode(code);
    if (preset == null) {
      state = state.copyWith(
        errorMessage: 'Unknown school code. Please verify with your school.',
      );
      return false;
    }

    state = state.copyWith(isLoading: true, clearError: true);
    try {
      final res = await _api.get(preset.origin, '/institute');
      final inst = InstituteInfo.fromJson(
        res['data'] as Map<String, dynamic>,
        preset.origin,
      );

      await _storage.clearAll();
      await _storage.saveInstitution(inst.code, inst.origin);

      state = state.copyWith(
        isLoading: false,
        isOffline: false,
        institute: inst,
        clearToken: true,
        clearUser: true,
        students: const [],
        clearSelectedStudent: true,
        studentGeneration: state.studentGeneration + 1,
      );
      return true;
    } on ApiException catch (e) {
      state = state.copyWith(isLoading: false, errorMessage: e.message);
      return false;
    } catch (e) {
      state = state.copyWith(
        isLoading: false,
        errorMessage: 'Unable to reach school server (${preset.origin}): $e',
      );
      return false;
    }
  }

  Future<bool> login(String login, String password) async {
    final inst = state.institute;
    if (inst == null) return false;

    state = state.copyWith(isLoading: true, clearError: true);
    try {
      final res = await _api.post(
        inst.origin,
        '/auth/login',
        body: {
          'login': login.trim(),
          'password': password,
          'device_name': 'porua-flutter',
        },
      );

      final data = res['data'] as Map<String, dynamic>;
      final token = data['token'] as String;
      final user = SessionUser.fromJson(data);

      await _storage.saveToken(token);
      await _storage.saveActiveRole(user.activeRole);

      final studentsRes =
          await _api.get(inst.origin, '/me/students', token: token);
      final students = ((studentsRes['data'] as List<dynamic>?) ?? [])
          .map((e) => StudentSummary.fromJson(e as Map<String, dynamic>))
          .toList();

      state = state.copyWith(
        isLoading: false,
        isOffline: false,
        token: token,
        user: user,
        students: students,
        selectedStudent: students.isNotEmpty ? students.first : null,
        studentGeneration: state.studentGeneration + 1,
      );
      return true;
    } on ApiException catch (e) {
      state = state.copyWith(isLoading: false, errorMessage: e.message);
      return false;
    } catch (_) {
      state = state.copyWith(
        isLoading: false,
        errorMessage: 'Network error while signing in.',
      );
      return false;
    }
  }

  Future<void> switchRole(String role) async {
    final inst = state.institute;
    final token = state.token;
    if (inst == null || token == null) return;

    state = state.copyWith(isLoading: true, clearError: true);
    try {
      final res = await _api.post(
        inst.origin,
        '/auth/role',
        token: token,
        body: {'role': role},
      );
      final data = res['data'] as Map<String, dynamic>;
      final newToken = data['token'] as String;
      await _storage.saveToken(newToken);
      await _storage.saveActiveRole(role);

      final meRes = await _api.get(inst.origin, '/me', token: newToken);
      final user = SessionUser.fromJson(meRes['data'] as Map<String, dynamic>);

      final studentsRes =
          await _api.get(inst.origin, '/me/students', token: newToken);
      final students = ((studentsRes['data'] as List<dynamic>?) ?? [])
          .map((e) => StudentSummary.fromJson(e as Map<String, dynamic>))
          .toList();

      state = state.copyWith(
        isLoading: false,
        token: newToken,
        user: user,
        students: students,
        selectedStudent: students.isNotEmpty ? students.first : null,
        studentGeneration: state.studentGeneration + 1,
      );
    } on ApiException catch (e) {
      state = state.copyWith(isLoading: false, errorMessage: e.message);
    }
  }

  void selectStudent(StudentSummary student) {
    if (state.selectedStudent?.id == student.id) return;
    state = state.copyWith(
      selectedStudent: student,
      studentGeneration: state.studentGeneration + 1,
    );
  }

  Future<void> setLocale(Locale locale) async {
    await _storage.saveLocale(locale.languageCode);
    state = state.copyWith(locale: locale);
  }

  void setThemeMode(ThemeMode mode) {
    state = state.copyWith(themeMode: mode);
  }

  Future<void> signOut({bool allDevices = false}) async {
    final inst = state.institute;
    final token = state.token;

    if (inst != null && token != null) {
      try {
        await _api.delete(
          inst.origin,
          allDevices ? '/auth/sessions' : '/auth/session',
          token: token,
        );
      } catch (_) {
        // Offline logout still clears local credentials immediately
      }
    }

    await _storage.clearAuthOnly();
    state = state.copyWith(
      clearToken: true,
      clearUser: true,
      students: const [],
      clearSelectedStudent: true,
      studentGeneration: state.studentGeneration + 1,
      clearError: true,
    );
  }

  Future<void> changeInstitution() async {
    await signOut();
    await _storage.clearAll();
    state = state.copyWith(
      clearInstitute: true,
      clearToken: true,
      clearUser: true,
      students: const [],
      clearSelectedStudent: true,
      studentGeneration: state.studentGeneration + 1,
      clearError: true,
    );
  }
}

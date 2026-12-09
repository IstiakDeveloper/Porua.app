import 'package:flutter_secure_storage/flutter_secure_storage.dart';

class SecureSessionStorage {
  SecureSessionStorage({FlutterSecureStorage? storage})
      : _storage = storage ?? const FlutterSecureStorage();

  final FlutterSecureStorage _storage;

  static const _keyToken = 'porua_bearer_token';
  static const _keyInstitutionCode = 'porua_institution_code';
  static const _keyInstitutionOrigin = 'porua_institution_origin';
  static const _keyActiveRole = 'porua_active_role';
  static const _keyLocale = 'porua_locale';

  Future<void> saveToken(String token) => _storage.write(key: _keyToken, value: token);
  Future<String?> readToken() => _storage.read(key: _keyToken);

  Future<void> saveInstitution(String code, String origin) async {
    await _storage.write(key: _keyInstitutionCode, value: code);
    await _storage.write(key: _keyInstitutionOrigin, value: origin);
  }

  Future<String?> readInstitutionCode() => _storage.read(key: _keyInstitutionCode);
  Future<String?> readInstitutionOrigin() => _storage.read(key: _keyInstitutionOrigin);

  Future<void> saveActiveRole(String role) => _storage.write(key: _keyActiveRole, value: role);
  Future<String?> readActiveRole() => _storage.read(key: _keyActiveRole);

  Future<void> saveLocale(String localeCode) => _storage.write(key: _keyLocale, value: localeCode);
  Future<String?> readLocale() => _storage.read(key: _keyLocale);

  Future<void> clearAuthOnly() async {
    await _storage.delete(key: _keyToken);
    await _storage.delete(key: _keyActiveRole);
  }

  Future<void> clearAll() async {
    await _storage.delete(key: _keyToken);
    await _storage.delete(key: _keyInstitutionCode);
    await _storage.delete(key: _keyInstitutionOrigin);
    await _storage.delete(key: _keyActiveRole);
  }
}

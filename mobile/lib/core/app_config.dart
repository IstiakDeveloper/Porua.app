enum AppFlavor { dev, staging, prod }

class InstitutionPreset {
  const InstitutionPreset({
    required this.code,
    required this.name,
    required this.origin,
  });

  final String code;
  final String name;
  final String origin;
}

class AppConfig {
  static const String flavorName = String.fromEnvironment(
    'APP_FLAVOR',
    defaultValue: 'prod',
  );

  static const String overrideOrigin = String.fromEnvironment(
    'API_ORIGIN',
    defaultValue: '',
  );

  static AppFlavor get flavor {
    switch (flavorName) {
      case 'dev':
        return AppFlavor.dev;
      case 'staging':
        return AppFlavor.staging;
      default:
        return AppFlavor.prod;
    }
  }

  /// Approved institution directory.
  static List<InstitutionPreset> get approvedInstitutions {
    if (overrideOrigin.isNotEmpty) {
      return [
        InstitutionPreset(
          code: 'MBNBD',
          name: 'MBNBD',
          origin: overrideOrigin,
        ),
        InstitutionPreset(
          code: 'PORUA',
          name: 'Porua',
          origin: overrideOrigin,
        ),
      ];
    }

    switch (flavor) {
      case AppFlavor.dev:
        return const [
          InstitutionPreset(
            code: 'MBNBD',
            name: 'Local Dev (Android Emulator)',
            origin: 'http://10.0.2.2:8000',
          ),
          InstitutionPreset(
            code: 'LOCAL',
            name: 'Local Dev (Desktop/Web)',
            origin: 'http://127.0.0.1:8000',
          ),
          InstitutionPreset(
            code: 'PORUA',
            name: 'Porua Local Dev',
            origin: 'http://10.0.2.2:8000',
          ),
        ];
      case AppFlavor.staging:
        return const [
          InstitutionPreset(
            code: 'MBNBD',
            name: 'MBNBD Staging',
            origin: 'https://mbnbd.com',
          ),
          InstitutionPreset(
            code: 'PORUA',
            name: 'Porua Staging',
            origin: 'https://mbnbd.com',
          ),
        ];
      case AppFlavor.prod:
        return const [
          InstitutionPreset(
            code: 'MBNBD',
            name: 'MBNBD',
            origin: 'https://mbnbd.com',
          ),
          InstitutionPreset(
            code: 'PORUA',
            name: 'Porua',
            origin: 'https://mbnbd.com',
          ),
        ];
    }
  }

  static InstitutionPreset? findByCode(String rawCode) {
    final normalized = rawCode.trim().toUpperCase();
    for (final preset in approvedInstitutions) {
      if (preset.code.toUpperCase() == normalized) {
        return preset;
      }
    }
    return null;
  }
}

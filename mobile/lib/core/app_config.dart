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
  /// Add new schools to this list anytime (or load from a central directory).
  static List<InstitutionPreset> get approvedInstitutions {
    if (overrideOrigin.isNotEmpty) {
      return [
        InstitutionPreset(
          code: 'MBNBD',
          name: 'Mousumi Bidyaniketon',
          origin: overrideOrigin,
        ),
      ];
    }

    return const [
      InstitutionPreset(
        code: 'MBNBD',
        name: 'Mousumi Bidyaniketon',
        origin: 'https://mbnbd.com',
      ),
    ];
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

class InstituteInfo {
  const InstituteInfo({
    required this.code,
    required this.name,
    required this.origin,
    required this.mode,
    required this.timezone,
    required this.currencyCode,
    required this.currencySymbol,
    required this.supportPhone,
    required this.supportEmail,
    required this.supportAddress,
    required this.maintenanceMode,
  });

  final String code;
  final String name;
  final String origin;
  final String mode;
  final String timezone;
  final String currencyCode;
  final String currencySymbol;
  final String supportPhone;
  final String supportEmail;
  final String supportAddress;
  final bool maintenanceMode;

  factory InstituteInfo.fromJson(Map<String, dynamic> json, String origin) {
    final support = (json['support_contact'] as Map<String, dynamic>?) ?? {};
    return InstituteInfo(
      code: (json['code'] as String?) ?? 'PORUA',
      name: (json['name'] as String?) ?? 'Porua',
      origin: origin,
      mode: (json['institute_mode'] as String?) ?? 'school',
      timezone: (json['timezone'] as String?) ?? 'Asia/Dhaka',
      currencyCode: (json['currency_code'] as String?) ?? 'BDT',
      currencySymbol: (json['currency_symbol'] as String?) ?? '৳',
      supportPhone: (support['phone'] as String?) ?? '',
      supportEmail: (support['email'] as String?) ?? '',
      supportAddress: (support['address'] as String?) ?? '',
      maintenanceMode: (json['maintenance_mode'] as bool?) ?? false,
    );
  }
}

class StudentSummary {
  const StudentSummary({
    required this.id,
    required this.fullName,
    required this.className,
    required this.sectionName,
    this.rollNumber,
    this.admissionNumber,
  });

  final int id;
  final String fullName;
  final String className;
  final String sectionName;
  final String? rollNumber;
  final String? admissionNumber;

  factory StudentSummary.fromJson(Map<String, dynamic> json) {
    return StudentSummary(
      id: (json['id'] as num).toInt(),
      fullName: (json['full_name'] as String?) ?? 'Student',
      className: (json['class_name'] as String?) ?? 'N/A',
      sectionName: (json['section_name'] as String?) ?? 'N/A',
      rollNumber: json['roll_number']?.toString(),
      admissionNumber: json['admission_number']?.toString(),
    );
  }
}

class SessionUser {
  const SessionUser({
    required this.id,
    required this.name,
    required this.activeRole,
    required this.permittedRoles,
    this.email,
    this.phone,
  });

  final int id;
  final String name;
  final String activeRole;
  final List<String> permittedRoles;
  final String? email;
  final String? phone;

  factory SessionUser.fromJson(Map<String, dynamic> json) {
    final userObj = (json['user'] as Map<String, dynamic>?) ?? json;
    return SessionUser(
      id: (userObj['id'] as num).toInt(),
      name: (userObj['name'] as String?) ?? '',
      activeRole: (json['active_role'] as String?) ?? 'student',
      permittedRoles: ((json['permitted_roles'] as List<dynamic>?) ?? [])
          .map((e) => e.toString())
          .toList(),
      email: userObj['email'] as String?,
      phone: userObj['phone'] as String?,
    );
  }
}

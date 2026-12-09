import 'package:flutter/material.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:go_router/go_router.dart';
import 'package:url_launcher/url_launcher.dart';

import '../../app/theme.dart';
import '../../core/session_state.dart';
import '../../l10n/app_localizations.dart';
import '../common/portal_widgets.dart';

class SettingsScreen extends ConsumerWidget {
  const SettingsScreen({super.key});

  Future<void> _launch(String uriString) async {
    final uri = Uri.parse(uriString);
    if (await canLaunchUrl(uri)) {
      await launchUrl(uri);
    }
  }

  @override
  Widget build(BuildContext context, WidgetRef ref) {
    final l10n = AppLocalizations.of(context)!;
    final session = ref.watch(sessionProvider);
    final inst = session.institute;
    final student = session.selectedStudent;

    return Scaffold(
      appBar: AppBar(
        title: Text(
          l10n.moreTab,
          style: const TextStyle(fontWeight: FontWeight.w800),
        ),
      ),
      body: ListView(
        padding: const EdgeInsets.all(16),
        children: [
          // Student Profile Hero Card
          if (student != null) ...[
            Container(
              padding: const EdgeInsets.all(16),
              decoration: BoxDecoration(
                gradient: const LinearGradient(
                  begin: Alignment.topLeft,
                  end: Alignment.bottomRight,
                  colors: [PoruaColors.deepNavy, PoruaColors.royalBlue],
                ),
                borderRadius: BorderRadius.circular(20),
              ),
              child: Row(
                children: [
                  CircleAvatar(
                    radius: 26,
                    backgroundColor: Colors.white.withAlpha(35),
                    foregroundColor: Colors.white,
                    child: Text(
                      student.fullName.isNotEmpty
                          ? student.fullName[0].toUpperCase()
                          : 'S',
                      style: const TextStyle(
                        fontSize: 20,
                        fontWeight: FontWeight.w800,
                      ),
                    ),
                  ),
                  const SizedBox(width: 14),
                  Expanded(
                    child: Column(
                      crossAxisAlignment: CrossAxisAlignment.start,
                      children: [
                        Text(
                          student.fullName,
                          style: const TextStyle(
                            color: Colors.white,
                            fontSize: 16,
                            fontWeight: FontWeight.w800,
                          ),
                          maxLines: 1,
                          overflow: TextOverflow.ellipsis,
                        ),
                        const SizedBox(height: 2),
                        Text(
                          '${student.className} · ${student.sectionName}'
                          '${student.admissionNumber != null ? ' · ${student.admissionNumber}' : ''}',
                          style: TextStyle(
                            color: Colors.white.withAlpha(200),
                            fontSize: 12,
                          ),
                        ),
                      ],
                    ),
                  ),
                  FilledButton.tonal(
                    style: FilledButton.styleFrom(
                      minimumSize: const Size(0, 36),
                      padding: const EdgeInsets.symmetric(horizontal: 12),
                      backgroundColor: Colors.white.withAlpha(32),
                      foregroundColor: Colors.white,
                    ),
                    onPressed: () => context.push('/profile'),
                    child: const Text('Profile'),
                  ),
                ],
              ),
            ),
            const SizedBox(height: 20),
          ],

          _SectionLabel('SERVICES'),
          const SizedBox(height: 8),
          Card(
            child: Column(
              children: [
                _MenuRow(
                  icon: Icons.notifications_rounded,
                  color: PoruaColors.skyBlue,
                  title: 'Notifications',
                  onTap: () => context.push('/notifications'),
                ),
                const _Hairline(),
                _MenuRow(
                  icon: Icons.receipt_long_rounded,
                  color: PoruaColors.royalBlue,
                  title: l10n.feesTitle,
                  onTap: () => context.push('/fees'),
                ),
                const _Hairline(),
                _MenuRow(
                  icon: Icons.campaign_rounded,
                  color: PoruaColors.warning,
                  title: l10n.noticesTitle,
                  onTap: () => context.push('/notices'),
                ),
                const _Hairline(),
                _MenuRow(
                  icon: Icons.calendar_month_rounded,
                  color: PoruaColors.skyBlue,
                  title: 'Academic Calendar',
                  onTap: () => context.push('/calendar'),
                ),
                const _Hairline(),
                _MenuRow(
                  icon: Icons.menu_book_rounded,
                  color: Colors.deepPurple,
                  title: 'Library Books',
                  onTap: () => context.push('/library'),
                ),
                if (student != null) ...[
                  const _Hairline(),
                  _MenuRow(
                    icon: Icons.badge_rounded,
                    color: PoruaColors.success,
                    title: 'Digital ID Card',
                    onTap: () => showDigitalIdCard(context, ref, student),
                  ),
                ],
              ],
            ),
          ),
          const SizedBox(height: 20),

          _SectionLabel('PREFERENCES'),
          const SizedBox(height: 8),
          Card(
            child: Padding(
              padding: const EdgeInsets.all(16),
              child: Column(
                crossAxisAlignment: CrossAxisAlignment.stretch,
                children: [
                  Text(
                    l10n.languageLabel,
                    style: Theme.of(context)
                        .textTheme
                        .titleSmall
                        ?.copyWith(fontWeight: FontWeight.w700),
                  ),
                  const SizedBox(height: 10),
                  SegmentedButton<String>(
                    segments: [
                      ButtonSegment(value: 'en', label: Text(l10n.english)),
                      ButtonSegment(value: 'bn', label: Text(l10n.bangla)),
                    ],
                    selected: {session.locale.languageCode},
                    onSelectionChanged: (sel) {
                      ref
                          .read(sessionProvider.notifier)
                          .setLocale(Locale(sel.first));
                    },
                  ),
                  const SizedBox(height: 16),
                  Text(
                    'Appearance',
                    style: Theme.of(context)
                        .textTheme
                        .titleSmall
                        ?.copyWith(fontWeight: FontWeight.w700),
                  ),
                  const SizedBox(height: 10),
                  SegmentedButton<ThemeMode>(
                    segments: const [
                      ButtonSegment(
                          value: ThemeMode.system, label: Text('Auto')),
                      ButtonSegment(
                          value: ThemeMode.light, label: Text('Light')),
                      ButtonSegment(value: ThemeMode.dark, label: Text('Dark')),
                    ],
                    selected: {session.themeMode},
                    onSelectionChanged: (sel) {
                      ref
                          .read(sessionProvider.notifier)
                          .setThemeMode(sel.first);
                    },
                  ),
                ],
              ),
            ),
          ),
          const SizedBox(height: 20),

          _SectionLabel('SUPPORT & PRIVACY'),
          const SizedBox(height: 8),
          Card(
            child: Column(
              children: [
                if (inst != null && inst.supportPhone.isNotEmpty) ...[
                  _MenuRow(
                    icon: Icons.phone_rounded,
                    color: PoruaColors.success,
                    title: l10n.schoolSupport,
                    subtitle: inst.supportPhone,
                    onTap: () => _launch('tel:${inst.supportPhone}'),
                  ),
                  const _Hairline(),
                ],
                if (inst != null && inst.supportEmail.isNotEmpty) ...[
                  _MenuRow(
                    icon: Icons.email_rounded,
                    color: PoruaColors.info,
                    title: 'Support Email',
                    subtitle: inst.supportEmail,
                    onTap: () => _launch('mailto:${inst.supportEmail}'),
                  ),
                  const _Hairline(),
                ],
                _MenuRow(
                  icon: Icons.privacy_tip_rounded,
                  color: Colors.blueGrey,
                  title: l10n.privacyPolicy,
                  subtitle: 'Read-only portal · Zero ad/tracking SDKs',
                  onTap: () {},
                ),
              ],
            ),
          ),
          const SizedBox(height: 24),

          OutlinedButton.icon(
            style: OutlinedButton.styleFrom(
              foregroundColor: PoruaColors.danger,
              side: BorderSide(color: PoruaColors.danger.withAlpha(90)),
              backgroundColor: PoruaColors.danger.withAlpha(14),
            ),
            onPressed: () => ref.read(sessionProvider.notifier).signOut(),
            icon: const Icon(Icons.logout_rounded),
            label: Text(l10n.signOut),
          ),
          const SizedBox(height: 16),
        ],
      ),
    );
  }
}

class _SectionLabel extends StatelessWidget {
  const _SectionLabel(this.text);

  final String text;

  @override
  Widget build(BuildContext context) {
    return Padding(
      padding: const EdgeInsets.only(left: 4),
      child: Text(
        text,
        style: Theme.of(context).textTheme.labelSmall?.copyWith(
              fontWeight: FontWeight.w800,
              letterSpacing: 0.8,
              color: Colors.blueGrey,
            ),
      ),
    );
  }
}

class _MenuRow extends StatelessWidget {
  const _MenuRow({
    required this.icon,
    required this.color,
    required this.title,
    required this.onTap,
    this.subtitle,
  });

  final IconData icon;
  final Color color;
  final String title;
  final String? subtitle;
  final VoidCallback onTap;

  @override
  Widget build(BuildContext context) {
    return ListTile(
      contentPadding: const EdgeInsets.symmetric(horizontal: 16, vertical: 4),
      leading: Container(
        padding: const EdgeInsets.all(9),
        decoration: BoxDecoration(
          color: color.withAlpha(24),
          borderRadius: BorderRadius.circular(11),
        ),
        child: Icon(icon, color: color, size: 20),
      ),
      title: Text(
        title,
        style: const TextStyle(fontWeight: FontWeight.w600, fontSize: 15),
      ),
      subtitle: subtitle != null ? Text(subtitle!) : null,
      trailing: const Icon(Icons.chevron_right, size: 20),
      onTap: onTap,
    );
  }
}

class _Hairline extends StatelessWidget {
  const _Hairline();

  @override
  Widget build(BuildContext context) {
    return Divider(
      height: 1,
      indent: 60,
      endIndent: 16,
      color: Theme.of(context).brightness == Brightness.dark
          ? Colors.white.withAlpha(18)
          : PoruaColors.borderLight,
    );
  }
}

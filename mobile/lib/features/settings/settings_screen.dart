import 'package:flutter/material.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:go_router/go_router.dart';
import 'package:url_launcher/url_launcher.dart';

import '../../app/theme.dart';
import '../../core/session_state.dart';
import '../../l10n/app_localizations.dart';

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
      appBar: AppBar(title: Text(l10n.moreTab)),
      body: ListView(
        children: [
          if (student != null)
            ListTile(
              leading: CircleAvatar(
                backgroundColor: PoruaColors.royalBlue,
                foregroundColor: Colors.white,
                child: Text(
                  student.fullName.isNotEmpty
                      ? student.fullName[0].toUpperCase()
                      : 'S',
                ),
              ),
              title: Text(
                student.fullName,
                style: const TextStyle(fontWeight: FontWeight.w700),
              ),
              subtitle: Text(
                '${student.className} · ${student.sectionName}'
                '${student.admissionNumber != null ? ' · ID ${student.admissionNumber}' : ''}',
              ),
              trailing: const Icon(Icons.chevron_right),
              onTap: () => context.push('/profile'),
            ),
          const Divider(),
          ListTile(
            leading: const Icon(Icons.receipt_long_outlined),
            title: Text(l10n.feesTitle),
            trailing: const Icon(Icons.chevron_right),
            onTap: () => context.push('/fees'),
          ),
          ListTile(
            leading: const Icon(Icons.campaign_outlined),
            title: Text(l10n.noticesTitle),
            trailing: const Icon(Icons.chevron_right),
            onTap: () => context.push('/notices'),
          ),
          ListTile(
            leading: const Icon(Icons.calendar_month_outlined),
            title: const Text('Academic Calendar'),
            trailing: const Icon(Icons.chevron_right),
            onTap: () => context.push('/calendar'),
          ),
          ListTile(
            leading: const Icon(Icons.menu_book_outlined),
            title: const Text('Library Books'),
            trailing: const Icon(Icons.chevron_right),
            onTap: () => context.push('/library'),
          ),
          const Divider(),
          ListTile(
            leading: const Icon(Icons.language),
            title: Text(l10n.languageLabel),
            trailing: SegmentedButton<String>(
              segments: [
                ButtonSegment(value: 'en', label: Text(l10n.english)),
                ButtonSegment(value: 'bn', label: Text(l10n.bangla)),
              ],
              selected: {session.locale.languageCode},
              onSelectionChanged: (sel) {
                ref.read(sessionProvider.notifier).setLocale(Locale(sel.first));
              },
            ),
          ),
          ListTile(
            leading: const Icon(Icons.dark_mode_outlined),
            title: const Text('Theme'),
            trailing: SegmentedButton<ThemeMode>(
              segments: const [
                ButtonSegment(value: ThemeMode.system, label: Text('Auto')),
                ButtonSegment(value: ThemeMode.light, label: Text('Light')),
                ButtonSegment(value: ThemeMode.dark, label: Text('Dark')),
              ],
              selected: {session.themeMode},
              onSelectionChanged: (sel) {
                ref.read(sessionProvider.notifier).setThemeMode(sel.first);
              },
            ),
          ),
          if (inst != null && inst.supportPhone.isNotEmpty)
            ListTile(
              leading: const Icon(Icons.phone_outlined),
              title: Text(l10n.schoolSupport),
              subtitle: Text(inst.supportPhone),
              onTap: () => _launch('tel:${inst.supportPhone}'),
            ),
          if (inst != null && inst.supportEmail.isNotEmpty)
            ListTile(
              leading: const Icon(Icons.email_outlined),
              title: const Text('Support Email'),
              subtitle: Text(inst.supportEmail),
              onTap: () => _launch('mailto:${inst.supportEmail}'),
            ),
          ListTile(
            leading: const Icon(Icons.privacy_tip_outlined),
            title: Text(l10n.privacyPolicy),
            subtitle: const Text('Read-only portal · Zero ad/tracking SDKs'),
          ),
          const Divider(),
          ListTile(
            leading: const Icon(Icons.logout, color: PoruaColors.danger),
            title: Text(
              l10n.signOut,
              style: const TextStyle(
                color: PoruaColors.danger,
                fontWeight: FontWeight.w600,
              ),
            ),
            onTap: () => ref.read(sessionProvider.notifier).signOut(),
          ),
        ],
      ),
    );
  }
}

import 'package:flutter/material.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:go_router/go_router.dart';

import '../../core/session_state.dart';
import '../../l10n/app_localizations.dart';

class SettingsScreen extends ConsumerWidget {
  const SettingsScreen({super.key});

  @override
  Widget build(BuildContext context, WidgetRef ref) {
    final l10n = AppLocalizations.of(context)!;
    final session = ref.watch(sessionProvider);
    final inst = session.institute;
    final user = session.user;

    return Scaffold(
      appBar: AppBar(title: Text(l10n.moreTab)),
      body: ListView(
        children: [
          if (user != null)
            ListTile(
              leading: const Icon(Icons.person_outline),
              title: Text(user.name),
              subtitle: Text('Role: ${user.activeRole.toUpperCase()}'),
            ),
          if (user != null && user.permittedRoles.length > 1)
            ListTile(
              leading: const Icon(Icons.switch_account_outlined),
              title: const Text('Switch Role'),
              subtitle: Text(user.permittedRoles.join(' / ')),
              onTap: () {
                final next = user.activeRole == 'parent' ? 'student' : 'parent';
                ref.read(sessionProvider.notifier).switchRole(next);
              },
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
                ref
                    .read(sessionProvider.notifier)
                    .setLocale(Locale(sel.first));
              },
            ),
          ),
          if (inst != null)
            ListTile(
              leading: const Icon(Icons.support_agent_outlined),
              title: Text(l10n.schoolSupport),
              subtitle: Text(
                '${inst.supportPhone} ${inst.supportEmail}'.trim(),
              ),
            ),
          ListTile(
            leading: const Icon(Icons.privacy_tip_outlined),
            title: Text(l10n.privacyPolicy),
            subtitle: const Text('Read-only portal · Zero ad/tracking SDKs'),
          ),
          const Divider(),
          ListTile(
            leading: const Icon(Icons.logout, color: Colors.red),
            title: Text(
              l10n.signOut,
              style: const TextStyle(color: Colors.red),
            ),
            onTap: () => ref.read(sessionProvider.notifier).signOut(),
          ),
        ],
      ),
    );
  }
}

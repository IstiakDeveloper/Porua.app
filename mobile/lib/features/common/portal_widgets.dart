import 'package:flutter/material.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';

import '../../core/models.dart';
import '../../core/session_state.dart';
import '../../l10n/app_localizations.dart';

class ActiveChildBanner extends ConsumerWidget {
  const ActiveChildBanner({super.key});

  @override
  Widget build(BuildContext context, WidgetRef ref) {
    final session = ref.watch(sessionProvider);
    final student = session.selectedStudent;
    final l10n = AppLocalizations.of(context)!;

    if (student == null) return const SizedBox.shrink();

    return Container(
      width: double.infinity,
      padding: const EdgeInsets.symmetric(horizontal: 16, vertical: 10),
      color: Theme.of(context).colorScheme.primaryContainer.withAlpha(110),
      child: Row(
        children: [
          CircleAvatar(
            radius: 18,
            child: Text(
              student.fullName.isNotEmpty ? student.fullName[0].toUpperCase() : 'S',
            ),
          ),
          const SizedBox(width: 12),
          Expanded(
            child: Column(
              crossAxisAlignment: CrossAxisAlignment.start,
              children: [
                Text(
                  student.fullName,
                  style: Theme.of(context).textTheme.titleSmall?.copyWith(
                        fontWeight: FontWeight.w600,
                      ),
                  maxLines: 1,
                  overflow: TextOverflow.ellipsis,
                ),
                Text(
                  '${student.className} · ${student.sectionName}'
                  '${student.rollNumber != null ? ' · Roll ${student.rollNumber}' : ''}',
                  style: Theme.of(context).textTheme.bodySmall,
                ),
              ],
            ),
          ),
          if (session.students.length > 1)
            TextButton.icon(
              onPressed: () => _showChildPicker(context, ref, session.students),
              icon: const Icon(Icons.swap_horiz, size: 18),
              label: Text(l10n.switchChild),
            ),
        ],
      ),
    );
  }

  void _showChildPicker(
    BuildContext context,
    WidgetRef ref,
    List<StudentSummary> students,
  ) {
    final l10n = AppLocalizations.of(context)!;
    showModalBottomSheet<void>(
      context: context,
      builder: (ctx) => SafeArea(
        child: Column(
          mainAxisSize: MainAxisSize.min,
          children: [
            Padding(
              padding: const EdgeInsets.all(16),
              child: Text(
                l10n.switchChild,
                style: Theme.of(ctx).textTheme.titleMedium,
              ),
            ),
            for (final child in students)
              ListTile(
                leading: CircleAvatar(
                  child: Text(
                    child.fullName.isNotEmpty ? child.fullName[0].toUpperCase() : 'S',
                  ),
                ),
                title: Text(child.fullName),
                subtitle: Text('${child.className} · ${child.sectionName}'),
                onTap: () {
                  ref.read(sessionProvider.notifier).selectStudent(child);
                  Navigator.of(ctx).pop();
                },
              ),
            const SizedBox(height: 8),
          ],
        ),
      ),
    );
  }
}

class UnlinkedStudentCard extends ConsumerWidget {
  const UnlinkedStudentCard({super.key});

  @override
  Widget build(BuildContext context, WidgetRef ref) {
    final l10n = AppLocalizations.of(context)!;
    final inst = ref.watch(sessionProvider).institute;

    return Center(
      child: Padding(
        padding: const EdgeInsets.all(24),
        child: Card(
          child: Padding(
            padding: const EdgeInsets.all(20),
            child: Column(
              mainAxisSize: MainAxisSize.min,
              children: [
                const Icon(Icons.person_off_outlined, size: 48),
                const SizedBox(height: 12),
                Text(
                  l10n.noLinkedStudents,
                  textAlign: TextAlign.center,
                  style: Theme.of(context).textTheme.bodyLarge,
                ),
                if (inst != null &&
                    (inst.supportPhone.isNotEmpty || inst.supportEmail.isNotEmpty)) ...[
                  const SizedBox(height: 12),
                  if (inst.supportPhone.isNotEmpty)
                    Text('Phone: ${inst.supportPhone}'),
                  if (inst.supportEmail.isNotEmpty)
                    Text('Email: ${inst.supportEmail}'),
                ],
              ],
            ),
          ),
        ),
      ),
    );
  }
}

class OfflineBanner extends StatelessWidget {
  const OfflineBanner({super.key});

  @override
  Widget build(BuildContext context) {
    final l10n = AppLocalizations.of(context)!;
    return Material(
      color: Colors.amber.shade800,
      child: Padding(
        padding: const EdgeInsets.symmetric(horizontal: 16, vertical: 6),
        child: Row(
          children: [
            const Icon(Icons.wifi_off, color: Colors.white, size: 16),
            const SizedBox(width: 8),
            Expanded(
              child: Text(
                l10n.offlineBanner,
                style: const TextStyle(color: Colors.white, fontSize: 12),
              ),
            ),
          ],
        ),
      ),
    );
  }
}

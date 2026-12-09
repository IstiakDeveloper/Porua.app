import 'package:flutter/material.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';

import '../../app/theme.dart';
import '../../core/models.dart';
import '../../core/session_state.dart';
import '../../l10n/app_localizations.dart';

class ActiveChildBanner extends ConsumerWidget {
  const ActiveChildBanner({super.key, this.onTapIdCard});

  final VoidCallback? onTapIdCard;

  @override
  Widget build(BuildContext context, WidgetRef ref) {
    final session = ref.watch(sessionProvider);
    final student = session.selectedStudent;
    final l10n = AppLocalizations.of(context)!;

    if (student == null) return const SizedBox.shrink();

    return Container(
      width: double.infinity,
      padding: const EdgeInsets.symmetric(horizontal: 16, vertical: 10),
      decoration: BoxDecoration(
        color: Theme.of(context).colorScheme.primary.withAlpha(18),
        border: Border(
          bottom: BorderSide(
            color: Theme.of(context).colorScheme.primary.withAlpha(35),
          ),
        ),
      ),
      child: Row(
        children: [
          InkWell(
            onTap: onTapIdCard ?? () => showDigitalIdCard(context, ref, student),
            borderRadius: BorderRadius.circular(20),
            child: CircleAvatar(
              radius: 19,
              backgroundColor: PoruaColors.royalBlue,
              foregroundColor: Colors.white,
              child: Text(
                student.fullName.isNotEmpty
                    ? student.fullName[0].toUpperCase()
                    : 'S',
                style: const TextStyle(fontWeight: FontWeight.bold),
              ),
            ),
          ),
          const SizedBox(width: 12),
          Expanded(
            child: InkWell(
              onTap: onTapIdCard ?? () => showDigitalIdCard(context, ref, student),
              child: Column(
                crossAxisAlignment: CrossAxisAlignment.start,
                children: [
                  Text(
                    student.fullName,
                    style: Theme.of(context).textTheme.titleSmall?.copyWith(
                          fontWeight: FontWeight.w700,
                        ),
                    maxLines: 1,
                    overflow: TextOverflow.ellipsis,
                  ),
                  Text(
                    '${student.className} · ${student.sectionName}'
                    '${student.rollNumber != null ? ' · Roll ${student.rollNumber}' : ''}'
                    '${student.admissionNumber != null ? ' · ID ${student.admissionNumber}' : ''}',
                    style: Theme.of(context).textTheme.bodySmall,
                    maxLines: 1,
                    overflow: TextOverflow.ellipsis,
                  ),
                ],
              ),
            ),
          ),
          if (session.students.length > 1)
            TextButton.icon(
              onPressed: () => _showChildPicker(context, ref, session.students),
              icon: const Icon(Icons.swap_horiz, size: 18),
              label: Text(l10n.switchChild),
            )
          else
            IconButton(
              tooltip: 'Digital ID Card',
              onPressed: () => showDigitalIdCard(context, ref, student),
              icon: const Icon(Icons.badge_outlined),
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
                  backgroundColor: PoruaColors.royalBlue,
                  foregroundColor: Colors.white,
                  child: Text(
                    child.fullName.isNotEmpty
                        ? child.fullName[0].toUpperCase()
                        : 'S',
                  ),
                ),
                title: Text(child.fullName),
                subtitle: Text(
                  '${child.className} · ${child.sectionName}'
                  '${child.admissionNumber != null ? ' · ${child.admissionNumber}' : ''}',
                ),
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

void showDigitalIdCard(
  BuildContext context,
  WidgetRef ref,
  StudentSummary student,
) {
  final inst = ref.read(sessionProvider).institute;
  showDialog<void>(
    context: context,
    builder: (ctx) => Dialog(
      shape: RoundedRectangleBorder(borderRadius: BorderRadius.circular(20)),
      child: Padding(
        padding: const EdgeInsets.all(20),
        child: Column(
          mainAxisSize: MainAxisSize.min,
          children: [
            Row(
              children: [
                Image.asset('assets/images/icon.png', height: 32),
                const SizedBox(width: 10),
                Expanded(
                  child: Text(
                    inst?.name ?? 'Porua',
                    style: Theme.of(ctx).textTheme.titleSmall?.copyWith(
                          fontWeight: FontWeight.w700,
                        ),
                  ),
                ),
                IconButton(
                  onPressed: () => Navigator.of(ctx).pop(),
                  icon: const Icon(Icons.close),
                ),
              ],
            ),
            const Divider(),
            const SizedBox(height: 8),
            CircleAvatar(
              radius: 36,
              backgroundColor: PoruaColors.royalBlue,
              foregroundColor: Colors.white,
              child: Text(
                student.fullName.isNotEmpty
                    ? student.fullName[0].toUpperCase()
                    : 'S',
                style: const TextStyle(fontSize: 28, fontWeight: FontWeight.bold),
              ),
            ),
            const SizedBox(height: 12),
            Text(
              student.fullName,
              style: Theme.of(ctx).textTheme.titleLarge?.copyWith(
                    fontWeight: FontWeight.bold,
                  ),
              textAlign: TextAlign.center,
            ),
            const SizedBox(height: 6),
            Text('${student.className} · Section ${student.sectionName}'),
            const SizedBox(height: 12),
            Container(
              width: double.infinity,
              padding: const EdgeInsets.all(12),
              decoration: BoxDecoration(
                color: PoruaColors.royalBlue.withAlpha(18),
                borderRadius: BorderRadius.circular(12),
              ),
              child: Column(
                children: [
                  Text('Student ID: ${student.admissionNumber ?? 'N/A'}'),
                  Text('Roll Number: ${student.rollNumber ?? 'N/A'}'),
                ],
              ),
            ),
          ],
        ),
      ),
    ),
  );
}

class SkeletonList extends StatelessWidget {
  const SkeletonList({super.key, this.count = 4});

  final int count;

  @override
  Widget build(BuildContext context) {
    final baseColor = Theme.of(context).brightness == Brightness.dark
        ? Colors.white.withAlpha(18)
        : Colors.blueGrey.withAlpha(24);
    return ListView.separated(
      padding: const EdgeInsets.all(16),
      itemCount: count,
      separatorBuilder: (_, _) => const SizedBox(height: 12),
      itemBuilder: (_, _) => Container(
        height: 76,
        decoration: BoxDecoration(
          color: baseColor,
          borderRadius: BorderRadius.circular(16),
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
                    (inst.supportPhone.isNotEmpty ||
                        inst.supportEmail.isNotEmpty)) ...[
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
      color: PoruaColors.warning,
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

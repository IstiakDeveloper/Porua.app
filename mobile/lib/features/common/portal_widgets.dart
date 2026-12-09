import 'package:flutter/material.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';

import '../../app/theme.dart';
import '../../core/models.dart';
import '../../core/session_state.dart';
import '../../l10n/app_localizations.dart';

class PoruaBrandLogo extends StatelessWidget {
  const PoruaBrandLogo({super.key, this.height = 48});

  final double height;

  @override
  Widget build(BuildContext context) {
    final isDark = Theme.of(context).brightness == Brightness.dark;
    final img = Image.asset(
      'assets/images/logo.png',
      height: height,
      fit: BoxFit.contain,
    );

    if (!isDark) return img;

    return Container(
      padding: EdgeInsets.symmetric(
        horizontal: height * 0.32,
        vertical: height * 0.18,
      ),
      decoration: BoxDecoration(
        color: const Color(0xFFF8FAFC),
        borderRadius: BorderRadius.circular(14),
        border: Border.all(color: Colors.white.withAlpha(60)),
      ),
      child: img,
    );
  }
}

class PoruaBrandIcon extends StatelessWidget {
  const PoruaBrandIcon({super.key, this.size = 32});

  final double size;

  @override
  Widget build(BuildContext context) {
    final isDark = Theme.of(context).brightness == Brightness.dark;
    final img = Image.asset(
      'assets/images/icon.png',
      height: size,
      width: size,
      fit: BoxFit.contain,
    );

    if (!isDark) return img;

    return Container(
      padding: EdgeInsets.all(size * 0.14),
      decoration: BoxDecoration(
        color: const Color(0xFFF8FAFC),
        borderRadius: BorderRadius.circular(size * 0.32),
        border: Border.all(color: Colors.white.withAlpha(60)),
      ),
      child: img,
    );
  }
}

class PoruaStatusPill extends StatelessWidget {
  const PoruaStatusPill({
    super.key,
    required this.label,
    required this.color,
    this.icon,
  });

  final String label;
  final Color color;
  final IconData? icon;

  @override
  Widget build(BuildContext context) {
    return Container(
      padding: const EdgeInsets.symmetric(horizontal: 10, vertical: 4),
      decoration: BoxDecoration(
        color: color.withAlpha(26),
        borderRadius: BorderRadius.circular(20),
        border: Border.all(color: color.withAlpha(65)),
      ),
      child: Row(
        mainAxisSize: MainAxisSize.min,
        children: [
          if (icon != null) ...[
            Icon(icon, size: 13, color: color),
            const SizedBox(width: 4),
          ],
          Text(
            label,
            style: TextStyle(
              color: color,
              fontSize: 11,
              fontWeight: FontWeight.w700,
              letterSpacing: 0.2,
            ),
          ),
        ],
      ),
    );
  }
}

class PoruaEmptyState extends StatelessWidget {
  const PoruaEmptyState({
    super.key,
    required this.icon,
    required this.title,
    this.subtitle,
    this.actionLabel,
    this.onAction,
  });

  final IconData icon;
  final String title;
  final String? subtitle;
  final String? actionLabel;
  final VoidCallback? onAction;

  @override
  Widget build(BuildContext context) {
    return Center(
      child: Padding(
        padding: const EdgeInsets.all(28),
        child: Column(
          mainAxisSize: MainAxisSize.min,
          children: [
            Container(
              padding: const EdgeInsets.all(18),
              decoration: BoxDecoration(
                color: PoruaColors.royalBlue.withAlpha(20),
                shape: BoxShape.circle,
              ),
              child: Icon(icon, size: 36, color: PoruaColors.royalBlue),
            ),
            const SizedBox(height: 16),
            Text(
              title,
              textAlign: TextAlign.center,
              style: Theme.of(context)
                  .textTheme
                  .titleMedium
                  ?.copyWith(fontWeight: FontWeight.w700),
            ),
            if (subtitle != null) ...[
              const SizedBox(height: 6),
              Text(
                subtitle!,
                textAlign: TextAlign.center,
                style: Theme.of(context).textTheme.bodySmall,
              ),
            ],
            if (actionLabel != null && onAction != null) ...[
              const SizedBox(height: 16),
              FilledButton(
                onPressed: onAction,
                child: Text(actionLabel!),
              ),
            ],
          ],
        ),
      ),
    );
  }
}

class ActiveChildBanner extends ConsumerWidget {
  const ActiveChildBanner({super.key, this.onTapIdCard});

  final VoidCallback? onTapIdCard;

  @override
  Widget build(BuildContext context, WidgetRef ref) {
    final session = ref.watch(sessionProvider);
    final student = session.selectedStudent;
    final l10n = AppLocalizations.of(context)!;

    if (student == null) return const SizedBox.shrink();

    final isDark = Theme.of(context).brightness == Brightness.dark;

    return Container(
      width: double.infinity,
      padding: const EdgeInsets.symmetric(horizontal: 16, vertical: 10),
      decoration: BoxDecoration(
        color: isDark ? PoruaColors.cardDark : Colors.white,
        border: Border(
          bottom: BorderSide(
            color: isDark
                ? Colors.white.withAlpha(20)
                : PoruaColors.borderLight,
          ),
        ),
      ),
      child: Row(
        children: [
          InkWell(
            onTap:
                onTapIdCard ?? () => showDigitalIdCard(context, ref, student),
            borderRadius: BorderRadius.circular(22),
            child: CircleAvatar(
              radius: 20,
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
              onTap:
                  onTapIdCard ?? () => showDigitalIdCard(context, ref, student),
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
                    '${student.admissionNumber != null ? ' · ${student.admissionNumber}' : ''}',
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
            IconButton.filledTonal(
              tooltip: 'Digital ID Card',
              onPressed: () => showDigitalIdCard(context, ref, student),
              icon: const Icon(Icons.badge_outlined, size: 20),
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
      showDragHandle: true,
      builder: (ctx) => SafeArea(
        child: Column(
          mainAxisSize: MainAxisSize.min,
          children: [
            Padding(
              padding: const EdgeInsets.only(bottom: 8),
              child: Text(
                l10n.switchChild,
                style: Theme.of(ctx)
                    .textTheme
                    .titleMedium
                    ?.copyWith(fontWeight: FontWeight.w700),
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
                title: Text(
                  child.fullName,
                  style: const TextStyle(fontWeight: FontWeight.w600),
                ),
                subtitle: Text(
                  '${child.className} · ${child.sectionName}'
                  '${child.admissionNumber != null ? ' · ${child.admissionNumber}' : ''}',
                ),
                onTap: () {
                  ref.read(sessionProvider.notifier).selectStudent(child);
                  Navigator.of(ctx).pop();
                },
              ),
            const SizedBox(height: 12),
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
      shape: RoundedRectangleBorder(borderRadius: BorderRadius.circular(24)),
      clipBehavior: Clip.antiAlias,
      child: Column(
        mainAxisSize: MainAxisSize.min,
        children: [
          Container(
            width: double.infinity,
            padding: const EdgeInsets.symmetric(horizontal: 20, vertical: 16),
            decoration: const BoxDecoration(
              gradient: LinearGradient(
                colors: [PoruaColors.deepNavy, PoruaColors.royalBlue],
              ),
            ),
            child: Row(
              children: [
                Container(
                  padding: const EdgeInsets.all(4),
                  decoration: BoxDecoration(
                    color: Colors.white,
                    borderRadius: BorderRadius.circular(8),
                  ),
                  child: Image.asset('assets/images/icon.png', height: 24),
                ),
                const SizedBox(width: 10),
                Expanded(
                  child: Text(
                    inst?.name ?? 'Porua',
                    style: const TextStyle(
                      color: Colors.white,
                      fontWeight: FontWeight.w700,
                      fontSize: 15,
                    ),
                  ),
                ),
                IconButton(
                  onPressed: () => Navigator.of(ctx).pop(),
                  icon: const Icon(Icons.close, color: Colors.white),
                ),
              ],
            ),
          ),
          Padding(
            padding: const EdgeInsets.all(20),
            child: Column(
              children: [
                CircleAvatar(
                  radius: 36,
                  backgroundColor: PoruaColors.royalBlue.withAlpha(24),
                  foregroundColor: PoruaColors.royalBlue,
                  child: Text(
                    student.fullName.isNotEmpty
                        ? student.fullName[0].toUpperCase()
                        : 'S',
                    style: const TextStyle(
                        fontSize: 28, fontWeight: FontWeight.bold),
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
                const SizedBox(height: 4),
                Text('${student.className} · Section ${student.sectionName}'),
                const SizedBox(height: 16),
                Container(
                  width: double.infinity,
                  padding: const EdgeInsets.all(14),
                  decoration: BoxDecoration(
                    color: PoruaColors.royalBlue.withAlpha(16),
                    borderRadius: BorderRadius.circular(14),
                  ),
                  child: Row(
                    mainAxisAlignment: MainAxisAlignment.spaceAround,
                    children: [
                      Column(
                        children: [
                          Text('STUDENT ID',
                              style: Theme.of(ctx).textTheme.labelSmall),
                          const SizedBox(height: 2),
                          Text(
                            student.admissionNumber ?? 'N/A',
                            style: const TextStyle(fontWeight: FontWeight.bold),
                          ),
                        ],
                      ),
                      Column(
                        children: [
                          Text('ROLL NO',
                              style: Theme.of(ctx).textTheme.labelSmall),
                          const SizedBox(height: 2),
                          Text(
                            student.rollNumber ?? 'N/A',
                            style: const TextStyle(fontWeight: FontWeight.bold),
                          ),
                        ],
                      ),
                    ],
                  ),
                ),
              ],
            ),
          ),
        ],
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
        height: 82,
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

    return PoruaEmptyState(
      icon: Icons.person_off_outlined,
      title: l10n.noLinkedStudents,
      subtitle: inst != null
          ? '${inst.supportPhone} ${inst.supportEmail}'.trim()
          : null,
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

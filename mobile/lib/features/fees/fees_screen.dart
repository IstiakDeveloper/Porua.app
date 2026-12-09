import 'package:flutter/material.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:go_router/go_router.dart';

import '../../app/theme.dart';
import '../../core/session_state.dart';
import '../../l10n/app_localizations.dart';
import '../common/portal_widgets.dart';

class FeesScreen extends ConsumerStatefulWidget {
  const FeesScreen({super.key});

  @override
  ConsumerState<FeesScreen> createState() => _FeesScreenState();
}

class _FeesScreenState extends ConsumerState<FeesScreen> {
  Map<String, dynamic>? _data;
  String _filter = 'all';
  bool _loading = true;
  String? _error;

  @override
  void initState() {
    super.initState();
    _load();
  }

  Future<void> _load() async {
    final session = ref.read(sessionProvider);
    final student = session.selectedStudent;
    final inst = session.institute;
    final token = session.token;
    if (student == null || inst == null || token == null) return;

    final reqGen = session.studentGeneration;
    final reqStudentId = student.id;

    try {
      final res = await ref.read(apiClientProvider).get(
            inst.origin,
            '/students/$reqStudentId/fees',
            token: token,
          );
      if (!mounted) return;
      final current = ref.read(sessionProvider);
      if (current.studentGeneration != reqGen ||
          current.selectedStudent?.id != reqStudentId) {
        return;
      }
      setState(() {
        _data = res['data'] as Map<String, dynamic>;
        _loading = false;
      });
    } catch (e) {
      if (!mounted) return;
      setState(() {
        _loading = false;
        _error = e.toString();
      });
    }
  }

  @override
  Widget build(BuildContext context) {
    final l10n = AppLocalizations.of(context)!;
    final session = ref.watch(sessionProvider);
    final symbol = session.institute?.currencySymbol ?? '৳';
    final summary = (_data?['summary'] as Map<String, dynamic>?) ?? {};
    final allItems = (_data?['items'] as List<dynamic>?) ?? [];
    final items = allItems.where((raw) {
      final fee = raw as Map<String, dynamic>;
      final status = fee['status'] as String? ?? '';
      if (_filter == 'due') {
        return status == 'pending' || status == 'partial' || status == 'overdue';
      }
      if (_filter == 'overdue') return status == 'overdue';
      if (_filter == 'paid') return status == 'paid';
      return true;
    }).toList();

    return Scaffold(
      appBar: AppBar(title: Text(l10n.feesTitle)),
      body: Column(
        children: [
          const ActiveChildBanner(),
          if (_data != null) ...[
            Padding(
              padding: const EdgeInsets.fromLTRB(16, 12, 16, 6),
              child: Row(
                children: [
                  Expanded(
                    child: Card(
                      child: Padding(
                        padding: const EdgeInsets.all(14),
                        child: Column(
                          crossAxisAlignment: CrossAxisAlignment.start,
                          children: [
                            Text(l10n.totalPaid,
                                style: Theme.of(context).textTheme.bodySmall),
                            const SizedBox(height: 4),
                            Text(
                              '$symbol${summary['total_paid'] ?? '0.00'}',
                              style: Theme.of(context)
                                  .textTheme
                                  .titleLarge
                                  ?.copyWith(
                                    color: PoruaColors.success,
                                    fontWeight: FontWeight.w800,
                                  ),
                            ),
                          ],
                        ),
                      ),
                    ),
                  ),
                  const SizedBox(width: 10),
                  Expanded(
                    child: Card(
                      child: Padding(
                        padding: const EdgeInsets.all(14),
                        child: Column(
                          crossAxisAlignment: CrossAxisAlignment.start,
                          children: [
                            Text(l10n.totalDue,
                                style: Theme.of(context).textTheme.bodySmall),
                            const SizedBox(height: 4),
                            Text(
                              '$symbol${summary['total_due'] ?? '0.00'}',
                              style: Theme.of(context)
                                  .textTheme
                                  .titleLarge
                                  ?.copyWith(
                                    color: PoruaColors.danger,
                                    fontWeight: FontWeight.w800,
                                  ),
                            ),
                          ],
                        ),
                      ),
                    ),
                  ),
                ],
              ),
            ),
            SingleChildScrollView(
              scrollDirection: Axis.horizontal,
              padding: const EdgeInsets.symmetric(horizontal: 16, vertical: 6),
              child: Row(
                children: [
                  for (final entry in const [
                    ('all', 'All'),
                    ('due', 'Due'),
                    ('overdue', 'Overdue'),
                    ('paid', 'Paid'),
                  ])
                    Padding(
                      padding: const EdgeInsets.only(right: 8),
                      child: FilterChip(
                        label: Text(entry.$2),
                        selected: _filter == entry.$1,
                        onSelected: (_) => setState(() => _filter = entry.$1),
                      ),
                    ),
                ],
              ),
            ),
          ],
          Expanded(
            child: _loading
                ? const SkeletonList(count: 4)
                : _error != null
                    ? PoruaEmptyState(
                        icon: Icons.cloud_off,
                        title: 'Could not load fees',
                        subtitle: _error,
                        actionLabel: l10n.retryBtn,
                        onAction: _load,
                      )
                    : items.isEmpty
                        ? const PoruaEmptyState(
                            icon: Icons.receipt_long_outlined,
                            title: 'No fee records',
                            subtitle: 'Nothing matches the selected filter.',
                          )
                        : ListView.separated(
                            padding: const EdgeInsets.all(16),
                            itemCount: items.length,
                            separatorBuilder: (_, _) =>
                                const SizedBox(height: 10),
                            itemBuilder: (ctx, i) {
                              final fee = items[i] as Map<String, dynamic>;
                              final status = fee['status'].toString();
                              final color = status == 'paid'
                                  ? PoruaColors.success
                                  : status == 'overdue'
                                      ? PoruaColors.danger
                                      : PoruaColors.warning;
                              return Card(
                                child: ListTile(
                                  contentPadding: const EdgeInsets.symmetric(
                                    horizontal: 16,
                                    vertical: 8,
                                  ),
                                  title: Text(
                                    fee['fee_type'] as String? ?? 'Fee',
                                    style: const TextStyle(
                                        fontWeight: FontWeight.w700),
                                  ),
                                  subtitle: Padding(
                                    padding: const EdgeInsets.only(top: 6),
                                    child: Row(
                                      children: [
                                        PoruaStatusPill(
                                          label: status.toUpperCase(),
                                          color: color,
                                        ),
                                        const SizedBox(width: 8),
                                        Expanded(
                                          child: Text(
                                            '${fee['receipt_number'] ?? '-'}',
                                            overflow: TextOverflow.ellipsis,
                                            style: Theme.of(ctx)
                                                .textTheme
                                                .bodySmall,
                                          ),
                                        ),
                                      ],
                                    ),
                                  ),
                                  trailing: Text(
                                    '$symbol${fee['total_amount']}',
                                    style: Theme.of(ctx)
                                        .textTheme
                                        .titleMedium
                                        ?.copyWith(fontWeight: FontWeight.w800),
                                  ),
                                  onTap: () => context
                                      .push('/fees/${fee['id']}/receipt'),
                                ),
                              );
                            },
                          ),
          ),
        ],
      ),
    );
  }
}

class ReceiptDetailScreen extends ConsumerStatefulWidget {
  const ReceiptDetailScreen({super.key, required this.feeId});

  final int feeId;

  @override
  ConsumerState<ReceiptDetailScreen> createState() =>
      _ReceiptDetailScreenState();
}

class _ReceiptDetailScreenState extends ConsumerState<ReceiptDetailScreen> {
  Map<String, dynamic>? _data;
  bool _loading = true;
  String? _error;

  @override
  void initState() {
    super.initState();
    _load();
  }

  Future<void> _load() async {
    final session = ref.read(sessionProvider);
    final student = session.selectedStudent;
    final inst = session.institute;
    final token = session.token;
    if (student == null || inst == null || token == null) return;

    try {
      final res = await ref.read(apiClientProvider).get(
            inst.origin,
            '/students/${student.id}/fees/${widget.feeId}/receipt',
            token: token,
          );
      if (!mounted) return;
      setState(() {
        _data = res['data'] as Map<String, dynamic>;
        _loading = false;
      });
    } catch (e) {
      if (!mounted) return;
      setState(() {
        _loading = false;
        _error = e.toString();
      });
    }
  }

  @override
  Widget build(BuildContext context) {
    final l10n = AppLocalizations.of(context)!;
    final session = ref.watch(sessionProvider);
    final inst = session.institute;
    final symbol = inst?.currencySymbol ?? '৳';
    final receipt = (_data?['receipt'] as Map<String, dynamic>?) ?? {};
    final lines = (receipt['lines'] as List<dynamic>?) ?? [];
    final status = receipt['status']?.toString() ?? '';

    return Scaffold(
      appBar: AppBar(
          title:
              Text('${l10n.receiptNumber} ${receipt['receipt_number'] ?? ''}')),
      body: Column(
        children: [
          const ActiveChildBanner(),
          Expanded(
            child: _loading
                ? const SkeletonList(count: 3)
                : _error != null
                    ? Center(child: Text(_error!))
                    : ListView(
                        padding: const EdgeInsets.all(16),
                        children: [
                          Card(
                            child: Padding(
                              padding: const EdgeInsets.all(20),
                              child: Column(
                                crossAxisAlignment: CrossAxisAlignment.start,
                                children: [
                                  Row(
                                    children: [
                                      const PoruaBrandLogo(height: 28),
                                      const Spacer(),
                                      PoruaStatusPill(
                                        label: status.toUpperCase(),
                                        color: status == 'paid'
                                            ? PoruaColors.success
                                            : PoruaColors.warning,
                                      ),
                                    ],
                                  ),
                                  const SizedBox(height: 14),
                                  Text(
                                    inst?.name ?? '',
                                    style: Theme.of(context)
                                        .textTheme
                                        .titleMedium
                                        ?.copyWith(fontWeight: FontWeight.w800),
                                  ),
                                  const SizedBox(height: 12),
                                  const _DashedLine(),
                                  const SizedBox(height: 12),
                                  _ReceiptRow(
                                    label: l10n.receiptNumber,
                                    value: '${receipt['receipt_number'] ?? '-'}',
                                  ),
                                  _ReceiptRow(
                                    label: 'Payment Date',
                                    value: '${receipt['payment_date'] ?? '-'}',
                                  ),
                                  _ReceiptRow(
                                    label: 'Method',
                                    value: '${receipt['payment_method'] ?? '-'}',
                                  ),
                                  _ReceiptRow(
                                    label: 'Collected By',
                                    value: '${receipt['collected_by'] ?? '-'}',
                                  ),
                                  const SizedBox(height: 12),
                                  const _DashedLine(),
                                  const SizedBox(height: 12),
                                  for (final line in lines) ...[
                                    Row(
                                      mainAxisAlignment:
                                          MainAxisAlignment.spaceBetween,
                                      children: [
                                        Expanded(
                                          child: Text(
                                            line['description'] as String? ??
                                                'Fee',
                                            style: const TextStyle(
                                                fontWeight: FontWeight.w700),
                                          ),
                                        ),
                                        Text(
                                          '$symbol${line['total_amount']}',
                                          style: const TextStyle(
                                              fontWeight: FontWeight.w800),
                                        ),
                                      ],
                                    ),
                                    const SizedBox(height: 4),
                                    Text(
                                      'Paid: $symbol${line['paid_amount']} · Due: $symbol${line['remaining_amount']}',
                                      style:
                                          Theme.of(context).textTheme.bodySmall,
                                    ),
                                  ],
                                ],
                              ),
                            ),
                          ),
                        ],
                      ),
          ),
        ],
      ),
    );
  }
}

class _ReceiptRow extends StatelessWidget {
  const _ReceiptRow({required this.label, required this.value});

  final String label;
  final String value;

  @override
  Widget build(BuildContext context) {
    return Padding(
      padding: const EdgeInsets.symmetric(vertical: 4),
      child: Row(
        mainAxisAlignment: MainAxisAlignment.spaceBetween,
        children: [
          Text(label, style: Theme.of(context).textTheme.bodySmall),
          Text(value, style: const TextStyle(fontWeight: FontWeight.w600)),
        ],
      ),
    );
  }
}

class _DashedLine extends StatelessWidget {
  const _DashedLine();

  @override
  Widget build(BuildContext context) {
    return LayoutBuilder(
      builder: (ctx, constraints) {
        const dashWidth = 6.0;
        final count = (constraints.constrainWidth() / (2 * dashWidth)).floor();
        return Row(
          mainAxisAlignment: MainAxisAlignment.spaceBetween,
          children: List.generate(
            count,
            (_) => const SizedBox(
              width: dashWidth,
              height: 1,
              child: DecoratedBox(
                decoration: BoxDecoration(color: PoruaColors.borderLight),
              ),
            ),
          ),
        );
      },
    );
  }
}

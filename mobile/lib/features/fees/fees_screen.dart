import 'package:flutter/material.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:go_router/go_router.dart';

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
    final items = (_data?['items'] as List<dynamic>?) ?? [];

    return Scaffold(
      appBar: AppBar(title: Text(l10n.feesTitle)),
      body: Column(
        children: [
          const ActiveChildBanner(),
          if (_data != null)
            Padding(
              padding: const EdgeInsets.all(16),
              child: Row(
                children: [
                  Expanded(
                    child: Card(
                      child: Padding(
                        padding: const EdgeInsets.all(12),
                        child: Column(
                          children: [
                            Text(l10n.totalPaid),
                            const SizedBox(height: 4),
                            Text(
                              '$symbol${summary['total_paid'] ?? '0.00'}',
                              style: Theme.of(context).textTheme.titleMedium,
                            ),
                          ],
                        ),
                      ),
                    ),
                  ),
                  Expanded(
                    child: Card(
                      child: Padding(
                        padding: const EdgeInsets.all(12),
                        child: Column(
                          children: [
                            Text(l10n.totalDue),
                            const SizedBox(height: 4),
                            Text(
                              '$symbol${summary['total_due'] ?? '0.00'}',
                              style: Theme.of(context).textTheme.titleMedium,
                            ),
                          ],
                        ),
                      ),
                    ),
                  ),
                ],
              ),
            ),
          Expanded(
            child: _loading
                ? const Center(child: CircularProgressIndicator())
                : _error != null
                    ? Center(child: Text(_error!))
                    : ListView.builder(
                        padding: const EdgeInsets.symmetric(horizontal: 16),
                        itemCount: items.length,
                        itemBuilder: (ctx, i) {
                          final fee = items[i] as Map<String, dynamic>;
                          return Card(
                            child: ListTile(
                              title: Text(fee['fee_type'] as String? ?? 'Fee'),
                              subtitle: Text(
                                '${fee['status'].toString().toUpperCase()} · '
                                '${l10n.receiptNumber}: ${fee['receipt_number'] ?? '-'}',
                              ),
                              trailing: Text(
                                '$symbol${fee['total_amount']}',
                                style: Theme.of(context).textTheme.titleSmall,
                              ),
                              onTap: () => context.push('/fees/${fee['id']}/receipt'),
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
    final symbol = session.institute?.currencySymbol ?? '৳';
    final receipt = (_data?['receipt'] as Map<String, dynamic>?) ?? {};
    final lines = (receipt['lines'] as List<dynamic>?) ?? [];

    return Scaffold(
      appBar: AppBar(title: Text('${l10n.receiptNumber} ${receipt['receipt_number'] ?? ''}')),
      body: Column(
        children: [
          const ActiveChildBanner(),
          Expanded(
            child: _loading
                ? const Center(child: CircularProgressIndicator())
                : _error != null
                    ? Center(child: Text(_error!))
                    : ListView(
                        padding: const EdgeInsets.all(16),
                        children: [
                          Card(
                            child: Padding(
                              padding: const EdgeInsets.all(16),
                              child: Column(
                                crossAxisAlignment: CrossAxisAlignment.start,
                                children: [
                                  Text(
                                    '${l10n.receiptNumber}: ${receipt['receipt_number'] ?? '-'}',
                                    style: Theme.of(context).textTheme.titleMedium,
                                  ),
                                  const SizedBox(height: 8),
                                  Text('Status: ${receipt['status']}'),
                                  Text('Date: ${receipt['payment_date'] ?? '-'}'),
                                  Text('Method: ${receipt['payment_method'] ?? '-'}'),
                                  Text('Collected by: ${receipt['collected_by'] ?? '-'}'),
                                ],
                              ),
                            ),
                          ),
                          const SizedBox(height: 12),
                          for (final line in lines)
                            Card(
                              child: ListTile(
                                title: Text(line['description'] as String? ?? 'Fee'),
                                subtitle: Text(
                                  'Paid: $symbol${line['paid_amount']} · '
                                  'Due: $symbol${line['remaining_amount']}',
                                ),
                                trailing: Text('$symbol${line['total_amount']}'),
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

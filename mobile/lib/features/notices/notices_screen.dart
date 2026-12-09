import 'package:flutter/material.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:go_router/go_router.dart';

import '../../app/theme.dart';
import '../../core/session_state.dart';
import '../../l10n/app_localizations.dart';
import '../common/portal_widgets.dart';

class NoticesScreen extends ConsumerStatefulWidget {
  const NoticesScreen({super.key});

  @override
  ConsumerState<NoticesScreen> createState() => _NoticesScreenState();
}

class _NoticesScreenState extends ConsumerState<NoticesScreen> {
  List<dynamic> _notices = [];
  String _search = '';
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
            '/students/${student.id}/notices',
            token: token,
          );
      if (!mounted) return;
      setState(() {
        _notices = (res['data'] as List<dynamic>?) ?? [];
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
    final filtered = _notices.where((raw) {
      if (_search.isEmpty) return true;
      final n = raw as Map<String, dynamic>;
      final q = _search.toLowerCase();
      return (n['title'] as String? ?? '').toLowerCase().contains(q) ||
          (n['content'] as String? ?? '').toLowerCase().contains(q);
    }).toList();

    return Scaffold(
      appBar: AppBar(title: Text(l10n.noticesTitle)),
      body: Column(
        children: [
          const ActiveChildBanner(),
          Padding(
            padding: const EdgeInsets.fromLTRB(16, 10, 16, 4),
            child: TextField(
              onChanged: (val) => setState(() => _search = val.trim()),
              decoration: const InputDecoration(
                hintText: 'Search notices...',
                prefixIcon: Icon(Icons.search),
                isDense: true,
              ),
            ),
          ),
          Expanded(
            child: _loading
                ? const SkeletonList(count: 4)
                : _error != null
                    ? Center(child: Text(_error!))
                    : filtered.isEmpty
                        ? const Center(child: Text('No notices found.'))
                        : ListView.builder(
                            padding: const EdgeInsets.all(16),
                            itemCount: filtered.length,
                            itemBuilder: (ctx, i) {
                              final notice = filtered[i] as Map<String, dynamic>;
                              final hasAttach =
                                  ((notice['attachments'] as List<dynamic>?) ?? [])
                                      .isNotEmpty;
                              return Card(
                                child: ListTile(
                                  leading: Icon(
                                    hasAttach
                                        ? Icons.attach_file
                                        : Icons.campaign_outlined,
                                    color: PoruaColors.royalBlue,
                                  ),
                                  title: Text(
                                    notice['title'] as String? ?? 'Notice',
                                    style: const TextStyle(
                                      fontWeight: FontWeight.w600,
                                    ),
                                  ),
                                  subtitle: Text(
                                    notice['content'] as String? ?? '',
                                    maxLines: 2,
                                    overflow: TextOverflow.ellipsis,
                                  ),
                                  trailing: const Icon(Icons.chevron_right),
                                  onTap: () =>
                                      context.push('/notices/${notice['id']}'),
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

class NoticeDetailScreen extends ConsumerStatefulWidget {
  const NoticeDetailScreen({super.key, required this.noticeId});

  final int noticeId;

  @override
  ConsumerState<NoticeDetailScreen> createState() => _NoticeDetailScreenState();
}

class _NoticeDetailScreenState extends ConsumerState<NoticeDetailScreen> {
  Map<String, dynamic>? _notice;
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
            '/students/${student.id}/notices/${widget.noticeId}',
            token: token,
          );
      if (!mounted) return;
      setState(() {
        _notice = res['data'] as Map<String, dynamic>;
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
    final attachments = (_notice?['attachments'] as List<dynamic>?) ?? [];

    return Scaffold(
      appBar: AppBar(title: Text(l10n.noticesTitle)),
      body: Column(
        children: [
          const ActiveChildBanner(),
          Expanded(
            child: _loading
                ? const SkeletonList(count: 2)
                : _error != null
                    ? Center(child: Text(_error!))
                    : SingleChildScrollView(
                        padding: const EdgeInsets.all(20),
                        child: Column(
                          crossAxisAlignment: CrossAxisAlignment.start,
                          children: [
                            Text(
                              _notice?['title'] as String? ?? '',
                              style: Theme.of(context)
                                  .textTheme
                                  .headlineSmall
                                  ?.copyWith(fontWeight: FontWeight.bold),
                            ),
                            const SizedBox(height: 8),
                            Text(
                              'By ${_notice?['created_by'] ?? 'Administration'}',
                              style: Theme.of(context).textTheme.bodySmall,
                            ),
                            const Divider(height: 24),
                            Text(
                              _notice?['content'] as String? ?? '',
                              style: Theme.of(context).textTheme.bodyLarge,
                            ),
                            if (attachments.isNotEmpty) ...[
                              const SizedBox(height: 24),
                              Text(
                                'Attachments',
                                style: Theme.of(context).textTheme.titleSmall,
                              ),
                              const SizedBox(height: 8),
                              for (final att in attachments)
                                Card(
                                  child: ListTile(
                                    leading: const Icon(
                                      Icons.insert_drive_file_outlined,
                                      color: PoruaColors.royalBlue,
                                    ),
                                    title: Text(
                                      att['name'] as String? ?? 'Attachment',
                                    ),
                                  ),
                                ),
                            ],
                          ],
                        ),
                      ),
          ),
        ],
      ),
    );
  }
}

import 'package:flutter/material.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:go_router/go_router.dart';

import '../../app/theme.dart';
import '../../core/session_state.dart';
import '../common/portal_widgets.dart';

final unreadNotificationCountProvider = StateProvider<int>((ref) => 0);

class NotificationsScreen extends ConsumerStatefulWidget {
  const NotificationsScreen({super.key});

  @override
  ConsumerState<NotificationsScreen> createState() =>
      _NotificationsScreenState();
}

class _NotificationsScreenState extends ConsumerState<NotificationsScreen> {
  List<dynamic> _items = [];
  String _category = 'all';
  bool _loading = true;
  String? _error;

  @override
  void initState() {
    super.initState();
    _load();
  }

  Future<void> _load() async {
    final session = ref.read(sessionProvider);
    final inst = session.institute;
    final token = session.token;
    if (inst == null || token == null) return;

    setState(() {
      _loading = true;
      _error = null;
    });

    try {
      final res = await ref.read(apiClientProvider).get(
            inst.origin,
            '/notifications',
            token: token,
            queryParameters: _category == 'all' ? null : {'type': _category},
          );
      if (!mounted) return;
      final unread = (res['unread_count'] as num?)?.toInt() ?? 0;
      ref.read(unreadNotificationCountProvider.notifier).state = unread;
      setState(() {
        _items = (res['data'] as List<dynamic>?) ?? [];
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

  Future<void> _markAllRead() async {
    final session = ref.read(sessionProvider);
    final inst = session.institute;
    final token = session.token;
    if (inst == null || token == null) return;

    await ref.read(apiClientProvider).post(
          inst.origin,
          '/notifications/read-all',
          token: token,
        );
    await _load();
  }

  Future<void> _openNotification(Map<String, dynamic> item) async {
    final session = ref.read(sessionProvider);
    final inst = session.institute;
    final token = session.token;
    final id = (item['id'] as num).toInt();
    final isRead = item['is_read'] == true;

    if (!isRead && inst != null && token != null) {
      try {
        await ref.read(apiClientProvider).post(
              inst.origin,
              '/notifications/$id/read',
              token: token,
            );
      } catch (_) {}
    }

    if (!mounted) return;

    final data = (item['data'] as Map<String, dynamic>?) ?? {};
    final studentId = (data['student_id'] as num?)?.toInt();
    if (studentId != null) {
      final match = session.students.where((s) => s.id == studentId);
      if (match.isNotEmpty) {
        ref.read(sessionProvider.notifier).selectStudent(match.first);
      }
    }

    final route = data['route'] as String?;
    if (route != null && route.isNotEmpty) {
      if (route == '/attendance' || route == '/results' || route == '/more') {
        context.go(route);
      } else {
        context.push(route);
      }
    } else {
      await _load();
    }
  }

  (IconData, Color) _iconForType(String type) {
    switch (type) {
      case 'attendance':
        return (Icons.event_available_rounded, PoruaColors.success);
      case 'fees':
        return (Icons.receipt_long_rounded, PoruaColors.royalBlue);
      case 'results':
        return (Icons.assessment_rounded, Colors.indigo);
      case 'notices':
        return (Icons.campaign_rounded, PoruaColors.warning);
      case 'library':
        return (Icons.menu_book_rounded, Colors.deepPurple);
      default:
        return (Icons.notifications_rounded, PoruaColors.skyBlue);
    }
  }

  @override
  Widget build(BuildContext context) {
    return Scaffold(
      appBar: AppBar(
        title: const Text(
          'Notifications',
          style: TextStyle(fontWeight: FontWeight.w800),
        ),
        actions: [
          TextButton(
            onPressed: _items.isEmpty ? null : _markAllRead,
            child: const Text('Mark all read'),
          ),
        ],
      ),
      body: Column(
        children: [
          SingleChildScrollView(
            scrollDirection: Axis.horizontal,
            padding: const EdgeInsets.symmetric(horizontal: 16, vertical: 8),
            child: Row(
              children: [
                for (final entry in const [
                  ('all', 'All'),
                  ('attendance', 'Attendance'),
                  ('fees', 'Fees'),
                  ('results', 'Results'),
                  ('notices', 'Notices'),
                  ('library', 'Library'),
                ])
                  Padding(
                    padding: const EdgeInsets.only(right: 8),
                    child: FilterChip(
                      label: Text(entry.$2),
                      selected: _category == entry.$1,
                      onSelected: (_) {
                        setState(() => _category = entry.$1);
                        _load();
                      },
                    ),
                  ),
              ],
            ),
          ),
          Expanded(
            child: _loading
                ? const SkeletonList(count: 5)
                : _error != null
                    ? PoruaEmptyState(
                        icon: Icons.cloud_off,
                        title: 'Could not load notifications',
                        subtitle: _error,
                        actionLabel: 'Retry',
                        onAction: _load,
                      )
                    : _items.isEmpty
                        ? const PoruaEmptyState(
                            icon: Icons.notifications_none_rounded,
                            title: 'No notifications yet',
                            subtitle:
                                'Attendance, fee receipts, results, and school notices will appear here.',
                          )
                        : RefreshIndicator(
                            onRefresh: _load,
                            child: ListView.separated(
                              padding: const EdgeInsets.all(16),
                              itemCount: _items.length,
                              separatorBuilder: (_, _) =>
                                  const SizedBox(height: 10),
                              itemBuilder: (ctx, i) {
                                final item = _items[i] as Map<String, dynamic>;
                                final isRead = item['is_read'] == true;
                                final (icon, color) = _iconForType(
                                    item['type'] as String? ?? '');
                                return Card(
                                  color: isRead
                                      ? null
                                      : PoruaColors.royalBlue.withAlpha(14),
                                  child: ListTile(
                                    contentPadding: const EdgeInsets.symmetric(
                                      horizontal: 16,
                                      vertical: 8,
                                    ),
                                    leading: Container(
                                      padding: const EdgeInsets.all(10),
                                      decoration: BoxDecoration(
                                        color: color.withAlpha(24),
                                        borderRadius: BorderRadius.circular(12),
                                      ),
                                      child: Icon(icon, color: color, size: 22),
                                    ),
                                    title: Row(
                                      children: [
                                        Expanded(
                                          child: Text(
                                            item['title'] as String? ??
                                                'Notification',
                                            style: TextStyle(
                                              fontWeight: isRead
                                                  ? FontWeight.w600
                                                  : FontWeight.w800,
                                            ),
                                          ),
                                        ),
                                        if (!isRead)
                                          Container(
                                            width: 8,
                                            height: 8,
                                            decoration: const BoxDecoration(
                                              color: PoruaColors.royalBlue,
                                              shape: BoxShape.circle,
                                            ),
                                          ),
                                      ],
                                    ),
                                    subtitle: Padding(
                                      padding: const EdgeInsets.only(top: 4),
                                      child: Text(
                                        item['message'] as String? ?? '',
                                        maxLines: 2,
                                        overflow: TextOverflow.ellipsis,
                                      ),
                                    ),
                                    onTap: () => _openNotification(item),
                                  ),
                                );
                              },
                            ),
                          ),
          ),
        ],
      ),
    );
  }
}

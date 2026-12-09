import 'package:flutter/material.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';

import '../../app/theme.dart';
import '../../core/api_client.dart';
import '../../core/session_state.dart';
import '../../l10n/app_localizations.dart';
import '../common/portal_widgets.dart';

class LoginScreen extends ConsumerStatefulWidget {
  const LoginScreen({super.key});

  @override
  ConsumerState<LoginScreen> createState() => _LoginScreenState();
}

class _LoginScreenState extends ConsumerState<LoginScreen> {
  final _loginController = TextEditingController();
  final _passwordController = TextEditingController();
  bool _obscure = true;

  @override
  void dispose() {
    _loginController.dispose();
    _passwordController.dispose();
    super.dispose();
  }

  Future<void> _submit() async {
    await ref
        .read(sessionProvider.notifier)
        .login(_loginController.text, _passwordController.text);
  }

  Future<void> _showRecoveryDialog() async {
    final controller = TextEditingController();
    final inst = ref.read(sessionProvider).institute;
    if (inst == null) return;

    await showDialog<void>(
      context: context,
      builder: (ctx) => AlertDialog(
        title: Text(AppLocalizations.of(context)!.forgotPassword),
        content: TextField(
          controller: controller,
          decoration: const InputDecoration(
            labelText: 'Student ID, Phone, or Email',
          ),
        ),
        actions: [
          TextButton(
            onPressed: () => Navigator.of(ctx).pop(),
            child: const Text('Cancel'),
          ),
          FilledButton(
            onPressed: () async {
              final messenger = ScaffoldMessenger.of(context);
              try {
                final res = await ref.read(apiClientProvider).post(
                  inst.origin,
                  '/auth/recovery',
                  body: {'login': controller.text.trim()},
                );
                if (!ctx.mounted) return;
                Navigator.of(ctx).pop();
                final msg =
                    (res['data']?['message'] as String?) ?? 'Recovery submitted.';
                messenger.showSnackBar(SnackBar(content: Text(msg)));
              } on ApiException catch (e) {
                if (!ctx.mounted) return;
                messenger.showSnackBar(SnackBar(content: Text(e.message)));
              }
            },
            child: const Text('Send'),
          ),
        ],
      ),
    );
    controller.dispose();
  }

  Future<void> _showActivateDialog() async {
    final loginCtrl = TextEditingController();
    final codeCtrl = TextEditingController();
    final passCtrl = TextEditingController();
    final confirmCtrl = TextEditingController();
    final inst = ref.read(sessionProvider).institute;
    if (inst == null) return;

    await showDialog<void>(
      context: context,
      builder: (ctx) => AlertDialog(
        title: Text(AppLocalizations.of(context)!.activateAccount),
        content: SingleChildScrollView(
          child: Column(
            mainAxisSize: MainAxisSize.min,
            children: [
              TextField(
                controller: loginCtrl,
                decoration:
                    const InputDecoration(labelText: 'Student ID / Phone'),
              ),
              const SizedBox(height: 10),
              TextField(
                controller: codeCtrl,
                decoration: const InputDecoration(labelText: 'Activation Code'),
              ),
              const SizedBox(height: 10),
              TextField(
                controller: passCtrl,
                obscureText: true,
                decoration:
                    const InputDecoration(labelText: 'New Password (min 8)'),
              ),
              const SizedBox(height: 10),
              TextField(
                controller: confirmCtrl,
                obscureText: true,
                decoration:
                    const InputDecoration(labelText: 'Confirm Password'),
              ),
            ],
          ),
        ),
        actions: [
          TextButton(
            onPressed: () => Navigator.of(ctx).pop(),
            child: const Text('Cancel'),
          ),
          FilledButton(
            onPressed: () async {
              final messenger = ScaffoldMessenger.of(context);
              try {
                await ref.read(apiClientProvider).post(
                  inst.origin,
                  '/auth/activate',
                  body: {
                    'login': loginCtrl.text.trim(),
                    'activation_code': codeCtrl.text.trim(),
                    'password': passCtrl.text,
                    'password_confirmation': confirmCtrl.text,
                  },
                );
                if (!ctx.mounted) return;
                Navigator.of(ctx).pop();
                messenger.showSnackBar(
                  const SnackBar(
                    content: Text('Account activated! Please sign in.'),
                  ),
                );
              } on ApiException catch (e) {
                if (!ctx.mounted) return;
                messenger.showSnackBar(SnackBar(content: Text(e.message)));
              }
            },
            child: const Text('Activate'),
          ),
        ],
      ),
    );
    loginCtrl.dispose();
    codeCtrl.dispose();
    passCtrl.dispose();
    confirmCtrl.dispose();
  }

  @override
  Widget build(BuildContext context) {
    final l10n = AppLocalizations.of(context)!;
    final session = ref.watch(sessionProvider);
    final inst = session.institute;

    return Scaffold(
      appBar: AppBar(
        title: Text(inst?.name ?? l10n.appTitle),
        actions: [
          TextButton(
            onPressed: () =>
                ref.read(sessionProvider.notifier).changeInstitution(),
            child: const Text('Change'),
          ),
        ],
      ),
      body: Center(
        child: SingleChildScrollView(
          padding: const EdgeInsets.all(24),
          child: ConstrainedBox(
            constraints: const BoxConstraints(maxWidth: 420),
            child: Column(
              crossAxisAlignment: CrossAxisAlignment.stretch,
              children: [
                const Center(
                  child: PoruaBrandIcon(size: 64),
                ),
                const SizedBox(height: 14),
                if (inst != null) ...[
                  Text(
                    inst.name,
                    style: Theme.of(context).textTheme.headlineSmall?.copyWith(
                          fontWeight: FontWeight.w800,
                        ),
                    textAlign: TextAlign.center,
                  ),
                  const SizedBox(height: 4),
                  Center(
                    child: Container(
                      padding: const EdgeInsets.symmetric(
                        horizontal: 10,
                        vertical: 4,
                      ),
                      decoration: BoxDecoration(
                        color: PoruaColors.royalBlue.withAlpha(20),
                        borderRadius: BorderRadius.circular(20),
                      ),
                      child: const Text(
                        'Unified Student Portal',
                        style: TextStyle(
                          color: PoruaColors.royalBlue,
                          fontSize: 12,
                          fontWeight: FontWeight.w700,
                        ),
                      ),
                    ),
                  ),
                  const SizedBox(height: 22),
                ],
                Card(
                  child: Padding(
                    padding: const EdgeInsets.all(20),
                    child: Column(
                      crossAxisAlignment: CrossAxisAlignment.stretch,
                      children: [
                        TextField(
                          controller: _loginController,
                          decoration: const InputDecoration(
                            labelText: 'Student ID / Phone / Email',
                            prefixIcon: Icon(Icons.badge_outlined),
                          ),
                        ),
                        const SizedBox(height: 14),
                        TextField(
                          controller: _passwordController,
                          obscureText: _obscure,
                          decoration: InputDecoration(
                            labelText: l10n.passwordLabel,
                            prefixIcon: const Icon(Icons.lock_outline),
                            suffixIcon: IconButton(
                              onPressed: () =>
                                  setState(() => _obscure = !_obscure),
                              icon: Icon(
                                _obscure
                                    ? Icons.visibility
                                    : Icons.visibility_off,
                              ),
                            ),
                          ),
                        ),
                        if (session.errorMessage != null) ...[
                          const SizedBox(height: 12),
                          Text(
                            session.errorMessage!,
                            style: TextStyle(
                                color: Theme.of(context).colorScheme.error),
                          ),
                        ],
                        const SizedBox(height: 18),
                        FilledButton(
                          onPressed: session.isLoading ? null : _submit,
                          child: session.isLoading
                              ? const SizedBox(
                                  height: 20,
                                  width: 20,
                                  child: CircularProgressIndicator(
                                    strokeWidth: 2,
                                    color: Colors.white,
                                  ),
                                )
                              : Text(l10n.signIn),
                        ),
                      ],
                    ),
                  ),
                ),
                const SizedBox(height: 12),
                Row(
                  mainAxisAlignment: MainAxisAlignment.spaceBetween,
                  children: [
                    TextButton(
                      onPressed: _showRecoveryDialog,
                      child: Text(l10n.forgotPassword),
                    ),
                    TextButton(
                      onPressed: _showActivateDialog,
                      child: Text(l10n.activateAccount),
                    ),
                  ],
                ),
              ],
            ),
          ),
        ),
      ),
    );
  }
}

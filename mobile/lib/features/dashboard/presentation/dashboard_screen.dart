import 'package:amigo_secreto/core/utils/formatters.dart';
import 'package:amigo_secreto/features/auth/application/auth_controller.dart';
import 'package:amigo_secreto/features/dashboard/application/dashboard_providers.dart';
import 'package:amigo_secreto/features/draws/application/draw_providers.dart';
import 'package:amigo_secreto/shared/widgets/primary_button.dart';
import 'package:amigo_secreto/shared/widgets/state_views.dart';
import 'package:go_router/go_router.dart';
import 'package:material_ui/material_ui.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';

class DashboardScreen extends ConsumerWidget {
  const DashboardScreen({super.key});

  @override
  Widget build(BuildContext context, WidgetRef ref) {
    final user = ref.watch(authControllerProvider).value;
    final summary = ref.watch(dashboardSummaryProvider);
    final draws = ref.watch(drawsListProvider(null));

    Future<void> refresh() async {
      ref.invalidate(dashboardSummaryProvider);
      ref.invalidate(drawsListProvider(null));
      await ref.read(dashboardSummaryProvider.future);
    }

    final firstName = (user?.name.split(' ').first) ?? '';

    return Scaffold(
      appBar: AppBar(title: const Text('Inicio')),
      body: summary.when(
        loading: () => const LoadingView(message: 'Cargando tu resumen…'),
        error: (error, _) =>
            ErrorView(message: describeError(error), onRetry: refresh),
        data: (data) => RefreshIndicator(
          onRefresh: refresh,
          child: ListView(
            padding: const EdgeInsets.all(20),
            children: [
              Text(
                firstName.isEmpty ? 'Hola' : 'Hola, $firstName',
                style: Theme.of(context).textTheme.headlineSmall,
              ),
              const SizedBox(height: 4),
              const Text('Esto es lo que tienes en marcha.'),
              const SizedBox(height: 20),
              GridView.count(
                crossAxisCount: 2,
                shrinkWrap: true,
                physics: const NeverScrollableScrollPhysics(),
                mainAxisSpacing: 12,
                crossAxisSpacing: 12,
                childAspectRatio: 1.30,
                children: [
                  _StatCard(
                    icon: Icons.card_giftcard_outlined,
                    label: 'Mis sorteos',
                    value: '${data.totalDraws}',
                  ),
                  _StatCard(
                    icon: Icons.celebration_outlined,
                    label: 'Activos',
                    value: '${data.activeDraws}',
                  ),
                  _StatCard(
                    icon: Icons.event_outlined,
                    label: 'Próximos intercambios',
                    value: '${data.upcomingExchanges}',
                  ),
                  _StatCard(
                    icon: Icons.edit_note_outlined,
                    label: 'Borradores',
                    value: '${data.draftDraws}',
                  ),
                ],
              ),
              if (data.notificationCount('failed') > 0) ...[
                const SizedBox(height: 14),
                AppCard(
                  child: Row(
                    children: [
                      Icon(
                        Icons.mark_email_unread_outlined,
                        color: Theme.of(context).colorScheme.error,
                      ),
                      const SizedBox(width: 12),
                      Expanded(
                        child: Text(
                          'Tienes ${data.notificationCount('failed')} notificación(es) fallida(s) por revisar.',
                        ),
                      ),
                    ],
                  ),
                ),
              ],
              const SizedBox(height: 20),
              PrimaryButton(
                label: 'Crear nuevo sorteo',
                icon: Icons.add,
                onPressed: () => context.go('/sorteos/nuevo'),
              ),
              const SizedBox(height: 26),
              Text(
                'Próximos sorteos',
                style: Theme.of(context).textTheme.titleLarge,
              ),
              const SizedBox(height: 12),
              draws.when(
                loading: () => const LoadingView(),
                error: (error, _) => ErrorView(
                  message: describeError(error),
                  onRetry: () => ref.invalidate(drawsListProvider(null)),
                ),
                data: (items) {
                  final today = DateTime.now();
                  final upcoming =
                      items
                          .where(
                            (d) => !d.eventDate.isBefore(
                              DateTime(today.year, today.month, today.day),
                            ),
                          )
                          .toList()
                        ..sort((a, b) => a.eventDate.compareTo(b.eventDate));
                  final shown = upcoming.isEmpty
                      ? items.take(3).toList()
                      : upcoming.take(3).toList();

                  if (shown.isEmpty) {
                    return const EmptyView(
                      title: 'Todavía no tienes sorteos',
                      message:
                          'Crea tu primer sorteo y agrega a tus participantes.',
                      actionLabel: 'Crear sorteo',
                    );
                  }

                  return Column(
                    children: [
                      for (final draw in shown)
                        Padding(
                          padding: const EdgeInsets.only(bottom: 12),
                          child: AppCard(
                            child: InkWell(
                              borderRadius: BorderRadius.circular(20),
                              onTap: () => context.go('/sorteos/${draw.id}'),
                              child: Row(
                                children: [
                                  Icon(
                                    Icons.card_giftcard,
                                    color: Theme.of(context)
                                        .colorScheme
                                        .primary,
                                  ),
                                  const SizedBox(width: 12),
                                  Expanded(
                                    child: Column(
                                      crossAxisAlignment:
                                          CrossAxisAlignment.start,
                                      children: [
                                        Text(
                                          draw.name,
                                          style: const TextStyle(
                                            fontWeight: FontWeight.w700,
                                          ),
                                        ),
                                        Text(
                                          '${Formatters.date(draw.eventDate)} · ${draw.label}',
                                        ),
                                      ],
                                    ),
                                  ),
                                  const Icon(Icons.chevron_right),
                                ],
                              ),
                            ),
                          ),
                        ),
                    ],
                  );
                },
              ),
            ],
          ),
        ),
      ),
    );
  }
}

class _StatCard extends StatelessWidget {
  const _StatCard({
    required this.icon,
    required this.label,
    required this.value,
  });

  final IconData icon;
  final String label;
  final String value;

  @override
  Widget build(BuildContext context) {
    final scheme = Theme.of(context).colorScheme;
    return AppCard(
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.start,
        mainAxisAlignment: MainAxisAlignment.center,
        children: [
          Icon(icon, color: scheme.secondary),
          const SizedBox(height: 8),
          Text(
            value,
            style: const TextStyle(fontSize: 26, fontWeight: FontWeight.w800),
          ),
          Text(label, style: Theme.of(context).textTheme.bodySmall),
        ],
      ),
    );
  }
}

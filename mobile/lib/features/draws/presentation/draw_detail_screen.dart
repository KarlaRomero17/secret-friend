import 'package:amigo_secreto/core/utils/formatters.dart';
import 'package:amigo_secreto/features/dashboard/application/dashboard_providers.dart';
import 'package:amigo_secreto/features/draws/application/draw_providers.dart';
import 'package:amigo_secreto/features/draws/data/repositories/draws_repository.dart';
import 'package:amigo_secreto/shared/widgets/primary_button.dart';
import 'package:amigo_secreto/shared/widgets/state_views.dart';
import 'package:go_router/go_router.dart';
import 'package:material_ui/material_ui.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';

class DrawDetailScreen extends ConsumerWidget {
  const DrawDetailScreen({super.key, required this.drawId});

  final int drawId;

  Future<void> _delete(BuildContext context, WidgetRef ref) async {
    final confirmed = await showDialog<bool>(
      context: context,
      builder: (dialogContext) => AlertDialog(
        title: const Text('Eliminar sorteo'),
        content: const Text(
          'Se eliminará el sorteo con sus participantes y exclusiones. Esta acción no se puede deshacer.',
        ),
        actions: [
          TextButton(
            onPressed: () => Navigator.of(dialogContext).pop(false),
            child: const Text('Cancelar'),
          ),
          FilledButton(
            onPressed: () => Navigator.of(dialogContext).pop(true),
            child: const Text('Eliminar'),
          ),
        ],
      ),
    );

    if (confirmed != true || !context.mounted) return;

    try {
      await ref.read(drawsRepositoryProvider).delete(drawId);
      ref.invalidate(drawsListProvider);
      ref.invalidate(dashboardSummaryProvider);
      if (context.mounted) context.go('/sorteos');
    } catch (error) {
      if (context.mounted) {
        ScaffoldMessenger.of(context)
            .showSnackBar(SnackBar(content: Text(describeError(error))));
      }
    }
  }

  Future<void> _redraw(BuildContext context, WidgetRef ref) async {
    final confirmed = await showDialog<bool>(
      context: context,
      builder: (dialogContext) => AlertDialog(
        title: const Text('Repetir el sorteo'),
        content: const Text(
          'Se generarán asignaciones nuevas. Solo es posible si aún no se envió ninguna notificación.',
        ),
        actions: [
          TextButton(
            onPressed: () => Navigator.of(dialogContext).pop(false),
            child: const Text('Cancelar'),
          ),
          FilledButton(
            onPressed: () => Navigator.of(dialogContext).pop(true),
            child: const Text('Repetir sorteo'),
          ),
        ],
      ),
    );

    if (confirmed != true || !context.mounted) return;

    try {
      await ref.read(drawsRepositoryProvider).redraw(drawId);
      ref.invalidate(drawDetailProvider(drawId));
      ref.invalidate(drawsListProvider);
      ref.invalidate(dashboardSummaryProvider);
      if (context.mounted) {
        context.push('/sorteos/$drawId/resultado');
      }
    } catch (error) {
      if (context.mounted) {
        ScaffoldMessenger.of(context)
            .showSnackBar(SnackBar(content: Text(describeError(error))));
      }
    }
  }

  @override
  Widget build(BuildContext context, WidgetRef ref) {
    final asyncDraw = ref.watch(drawDetailProvider(drawId));

    Future<void> refresh() async {
      ref.invalidate(drawDetailProvider(drawId));
      await ref.read(drawDetailProvider(drawId).future);
    }

    return Scaffold(
      appBar: AppBar(
        title: const Text('Detalle del sorteo'),
        actions: [
          asyncDraw.maybeWhen(
            data: (draw) => draw.isEditable
                ? IconButton(
                    icon: const Icon(Icons.delete_outline),
                    tooltip: 'Eliminar sorteo',
                    onPressed: () => _delete(context, ref),
                  )
                : const SizedBox.shrink(),
            orElse: () => const SizedBox.shrink(),
          ),
        ],
      ),
      body: asyncDraw.when(
        loading: () => const LoadingView(),
        error: (error, _) =>
            ErrorView(message: describeError(error), onRetry: refresh),
        data: (draw) => RefreshIndicator(
          onRefresh: refresh,
          child: ListView(
            padding: const EdgeInsets.all(20),
            children: [
              AppCard(
                child: Column(
                  crossAxisAlignment: CrossAxisAlignment.start,
                  children: [
                    Row(
                      crossAxisAlignment: CrossAxisAlignment.start,
                      children: [
                        Expanded(
                          child: Text(
                            draw.name,
                            style: Theme.of(context).textTheme.titleLarge,
                          ),
                        ),
                        Chip(label: Text(draw.label)),
                      ],
                    ),
                    if (draw.description != null &&
                        draw.description!.isNotEmpty) ...[
                      const SizedBox(height: 10),
                      Text(draw.description!),
                    ],
                    const SizedBox(height: 14),
                    _InfoRow(
                      icon: Icons.event_outlined,
                      label: 'Fecha del intercambio',
                      value: Formatters.date(draw.eventDate),
                    ),
                    _InfoRow(
                      icon: Icons.savings_outlined,
                      label: 'Presupuesto',
                      value: Formatters.money(draw.budget),
                    ),
                    _InfoRow(
                      icon: Icons.people_outline,
                      label: 'Participantes',
                      value: '${draw.participantsCount}',
                    ),
                    _InfoRow(
                      icon: Icons.email_outlined,
                      label: 'Notificaciones registradas',
                      value: '${draw.notificationsCount}',
                    ),
                    if (draw.drawnAt != null)
                      _InfoRow(
                        icon: Icons.casino_outlined,
                        label: 'Sorteado el',
                        value: Formatters.date(draw.drawnAt),
                      ),
                  ],
                ),
              ),
              if (draw.isDrawn) ...[
                const SizedBox(height: 14),
                const _FrozenBanner(),
              ],
              const SizedBox(height: 20),
              if (!draw.isDrawn) ...[
                PrimaryButton(
                  label: 'Realizar sorteo',
                  icon: Icons.casino_outlined,
                  onPressed: () => context.push('/sorteos/$drawId/sortear'),
                ),
                const SizedBox(height: 12),
                OutlinedButton.icon(
                  onPressed: () => context.push('/sorteos/$drawId/editar'),
                  icon: const Icon(Icons.edit_outlined),
                  label: const Text('Editar sorteo'),
                ),
                const SizedBox(height: 12),
              ] else ...[
                PrimaryButton(
                  label: 'Ver resultado',
                  icon: Icons.card_giftcard,
                  onPressed: () => context.push('/sorteos/$drawId/resultado'),
                ),
                const SizedBox(height: 12),
                OutlinedButton.icon(
                  onPressed: () => _redraw(context, ref),
                  icon: const Icon(Icons.refresh),
                  label: const Text('Repetir sorteo'),
                ),
                const SizedBox(height: 12),
              ],
              OutlinedButton.icon(
                onPressed: () => context.push('/sorteos/$drawId/participantes'),
                icon: const Icon(Icons.people_outline),
                label: const Text('Participantes'),
              ),
              const SizedBox(height: 12),
              OutlinedButton.icon(
                onPressed: () => context.push('/sorteos/$drawId/exclusiones'),
                icon: const Icon(Icons.block_outlined),
                label: const Text('Exclusiones'),
              ),
              const SizedBox(height: 12),
              OutlinedButton.icon(
                onPressed: () =>
                    context.push('/sorteos/$drawId/notificaciones'),
                icon: const Icon(Icons.chat_outlined),
                label: const Text('Notificaciones'),
              ),
            ],
          ),
        ),
      ),
    );
  }
}

class _FrozenBanner extends StatelessWidget {
  const _FrozenBanner();

  @override
  Widget build(BuildContext context) {
    final scheme = Theme.of(context).colorScheme;
    return Container(
      padding: const EdgeInsets.all(14),
      decoration: BoxDecoration(
        color: scheme.secondary.withValues(alpha: 0.14),
        borderRadius: BorderRadius.circular(16),
      ),
      child: const Row(
        crossAxisAlignment: CrossAxisAlignment.start,
        children: [
          Icon(Icons.lock_outline, size: 20),
          SizedBox(width: 10),
          Expanded(
            child: Text(
              'Sorteo realizado. Los datos ya no pueden modificarse y las asignaciones son privadas.',
            ),
          ),
        ],
      ),
    );
  }
}

class _InfoRow extends StatelessWidget {
  const _InfoRow({
    required this.icon,
    required this.label,
    required this.value,
  });

  final IconData icon;
  final String label;
  final String value;

  @override
  Widget build(BuildContext context) {
    return Padding(
      padding: const EdgeInsets.only(bottom: 10),
      child: Row(
        children: [
          Icon(icon, size: 20, color: Theme.of(context).colorScheme.primary),
          const SizedBox(width: 10),
          Expanded(child: Text(label)),
          Text(value, style: const TextStyle(fontWeight: FontWeight.w700)),
        ],
      ),
    );
  }
}

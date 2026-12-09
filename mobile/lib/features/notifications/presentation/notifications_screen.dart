import 'package:amigo_secreto/core/utils/formatters.dart';
import 'package:amigo_secreto/features/dashboard/application/dashboard_providers.dart';
import 'package:amigo_secreto/features/draws/application/draw_providers.dart';
import 'package:amigo_secreto/features/notifications/application/notification_providers.dart';
import 'package:amigo_secreto/features/notifications/data/models/notification_item.dart';
import 'package:amigo_secreto/features/notifications/data/repositories/notifications_repository.dart';
import 'package:amigo_secreto/shared/widgets/primary_button.dart';
import 'package:amigo_secreto/shared/widgets/state_views.dart';
import 'package:go_router/go_router.dart';
import 'package:material_ui/material_ui.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';

class NotificationsScreen extends ConsumerStatefulWidget {
  const NotificationsScreen({super.key, required this.drawId});

  final int drawId;

  @override
  ConsumerState<NotificationsScreen> createState() =>
      _NotificationsScreenState();
}

class _NotificationsScreenState extends ConsumerState<NotificationsScreen> {
  bool _sending = false;
  final Set<int> _retrying = {};

  void _invalidate() {
    ref.invalidate(notificationsProvider(widget.drawId));
    ref.invalidate(drawDetailProvider(widget.drawId));
    ref.invalidate(drawsListProvider);
    ref.invalidate(dashboardSummaryProvider);
  }

  String _channelPhrase(Iterable<NotificationItem> items) {
    final channels = items.map((item) => item.channel).toSet();
    if (channels.length == 1 && channels.contains('sms')) return 'por SMS';
    if (channels.length == 1 && channels.contains('whatsapp')) {
      return 'por WhatsApp';
    }
    return 'por mensaje privado';
  }

  Future<void> _notify() async {
    final currentItems = switch (ref.read(notificationsProvider(widget.drawId))) {
      AsyncData(:final value) => value,
      _ => const <NotificationItem>[],
    };
    final confirmed = await showDialog<bool>(
      context: context,
      builder: (dialogContext) => AlertDialog(
        title: const Text('Enviar notificaciones'),
        content: Text(
          'Cada participante recibirá en privado ${_channelPhrase(currentItems)} quién es su amigo secreto. Las asignaciones no se mostrarán en la app.',
        ),
        actions: [
          TextButton(
            onPressed: () => Navigator.of(dialogContext).pop(false),
            child: const Text('Cancelar'),
          ),
          FilledButton(
            onPressed: () => Navigator.of(dialogContext).pop(true),
            child: const Text('Enviar ahora'),
          ),
        ],
      ),
    );

    if (confirmed != true || !mounted) return;

    setState(() => _sending = true);
    try {
      final dispatched = await ref
          .read(notificationsRepositoryProvider)
          .notify(widget.drawId);
      _invalidate();
      if (mounted) {
        ScaffoldMessenger.of(context).showSnackBar(
          SnackBar(
            content: Text(
              dispatched == 0
                  ? 'No había notificaciones pendientes.'
                  : 'Se pusieron en cola $dispatched envío(s).',
            ),
          ),
        );
      }
    } catch (error) {
      if (mounted) {
        ScaffoldMessenger.of(context)
            .showSnackBar(SnackBar(content: Text(describeError(error))));
      }
    } finally {
      if (mounted) setState(() => _sending = false);
    }
  }

  Future<void> _retry(NotificationItem item) async {
    setState(() => _retrying.add(item.id));
    try {
      await ref
          .read(notificationsRepositoryProvider)
          .retry(widget.drawId, item.id);
      _invalidate();
      if (mounted) {
        ScaffoldMessenger.of(context).showSnackBar(
          const SnackBar(content: Text('Reintento puesto en cola.')),
        );
      }
    } catch (error) {
      if (mounted) {
        ScaffoldMessenger.of(context)
            .showSnackBar(SnackBar(content: Text(describeError(error))));
      }
    } finally {
      if (mounted) setState(() => _retrying.remove(item.id));
    }
  }

  @override
  Widget build(BuildContext context) {
    final drawAsync = ref.watch(drawDetailProvider(widget.drawId));
    final notificationsAsync = ref.watch(notificationsProvider(widget.drawId));

    Future<void> refresh() async {
      _invalidate();
      await ref.read(notificationsProvider(widget.drawId).future);
    }

    return Scaffold(
      appBar: AppBar(title: const Text('Notificaciones')),
      body: drawAsync.when(
        loading: () => const LoadingView(),
        error: (error, _) => ErrorView(message: describeError(error)),
        data: (draw) => notificationsAsync.when(
          loading: () => const LoadingView(),
          error: (error, _) =>
              ErrorView(message: describeError(error), onRetry: refresh),
          data: (items) {
            final pending = items.where((i) => i.status == 'pending').length;
            final counts = <String, int>{};
            for (final item in items) {
              counts[item.status] = (counts[item.status] ?? 0) + 1;
            }

            return RefreshIndicator(
              onRefresh: refresh,
              child: ListView(
                padding: const EdgeInsets.all(20),
                children: [
                  AppCard(
                    child: Column(
                      crossAxisAlignment: CrossAxisAlignment.start,
                      children: [
                        Text(
                          draw.name,
                          style: Theme.of(context).textTheme.titleMedium,
                        ),
                        const SizedBox(height: 8),
                        Text(
                          draw.isDrawn
                              ? 'Cada participante recibirá su asignación en privado ${_channelPhrase(items)}. Aquí solo verás el estado de cada envío.'
                              : 'Realiza primero el sorteo: al hacerlo se crearán las notificaciones pendientes.',
                        ),
                        if (items.isNotEmpty) ...[
                          const SizedBox(height: 12),
                          Wrap(
                            spacing: 8,
                            runSpacing: 8,
                            children: [
                              for (final entry in counts.entries)
                                Chip(
                                  avatar: Icon(_iconFor(entry.key), size: 16),
                                  label: Text(
                                    '${_labelFor(entry.key)}: ${entry.value}',
                                  ),
                                ),
                            ],
                          ),
                        ],
                      ],
                    ),
                  ),
                  const SizedBox(height: 16),
                  if (!draw.isDrawn)
                    PrimaryButton(
                      label: 'Ir a realizar el sorteo',
                      icon: Icons.casino_outlined,
                      onPressed: () =>
                          context.push('/sorteos/${widget.drawId}/sortear'),
                    )
                  else
                    PrimaryButton(
                      label: 'Enviar notificaciones pendientes',
                      icon: Icons.send_outlined,
                      loading: _sending,
                      onPressed: pending == 0 ? null : _notify,
                    ),
                  const SizedBox(height: 20),
                  if (items.isEmpty)
                    const EmptyView(
                      title: 'Sin notificaciones',
                      message: 'Este sorteo todavía no tiene notificaciones registradas.',
                      icon: Icons.mark_email_unread_outlined,
                    )
                  else
                    for (final item in items)
                      Padding(
                        padding: const EdgeInsets.only(bottom: 12),
                        child: _NotificationCard(
                          item: item,
                          retrying: _retrying.contains(item.id),
                          onRetry: item.isFailed ? () => _retry(item) : null,
                        ),
                      ),
                ],
              ),
            );
          },
        ),
      ),
    );
  }

  IconData _iconFor(String status) {
    return switch (status) {
      'pending' => Icons.schedule,
      'queued' => Icons.hourglass_top,
      'sent' => Icons.send_outlined,
      'delivered' => Icons.done_all,
      'read' => Icons.mark_email_read_outlined,
      'failed' => Icons.error_outline,
      'simulated' => Icons.science_outlined,
      _ => Icons.circle_outlined,
    };
  }

  String _labelFor(String status) {
    return switch (status) {
      'pending' => 'Pendientes',
      'queued' => 'En cola',
      'sent' => 'Enviadas',
      'delivered' => 'Entregadas',
      'read' => 'Leídas',
      'failed' => 'Fallidas',
      'simulated' => 'Simuladas',
      _ => status,
    };
  }
}

class _NotificationCard extends StatelessWidget {
  const _NotificationCard({
    required this.item,
    required this.retrying,
    this.onRetry,
  });

  final NotificationItem item;
  final bool retrying;
  final VoidCallback? onRetry;

  @override
  Widget build(BuildContext context) {
    final scheme = Theme.of(context).colorScheme;
    final name = item.participantName ?? 'Participante';

    return AppCard(
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.start,
        children: [
          Row(
            crossAxisAlignment: CrossAxisAlignment.start,
            children: [
              CircleAvatar(
                backgroundColor: scheme.primary.withValues(alpha: 0.14),
                child: Text(
                  name.isEmpty ? '?' : name[0].toUpperCase(),
                  style: TextStyle(
                    color: scheme.primary,
                    fontWeight: FontWeight.w700,
                  ),
                ),
              ),
              const SizedBox(width: 12),
              Expanded(
                child: Column(
                  crossAxisAlignment: CrossAxisAlignment.start,
                  children: [
                    Text(
                      name,
                      style: const TextStyle(fontWeight: FontWeight.w700),
                    ),
                    Text(item.phoneMasked ?? '•••'),
                    Text('Canal: ${item.channelLabel}'),
                  ],
                ),
              ),
              Chip(label: Text(item.label)),
            ],
          ),
          const SizedBox(height: 10),
          if (item.attempts > 0) Text('Intentos: ${item.attempts}'),
          if (item.sentAt != null)
            Text('Enviado: ${Formatters.dateTime(item.sentAt)}'),
          if (item.deliveredAt != null)
            Text('Entregado: ${Formatters.dateTime(item.deliveredAt)}'),
          if (item.readAt != null)
            Text('Leído: ${Formatters.dateTime(item.readAt)}'),
          if (item.errorMessage != null && item.errorMessage!.isNotEmpty) ...[
            const SizedBox(height: 8),
            Text(item.errorMessage!, style: TextStyle(color: scheme.error)),
          ],
          if (onRetry != null) ...[
            const SizedBox(height: 12),
            Align(
              alignment: Alignment.centerRight,
              child: OutlinedButton.icon(
                onPressed: retrying ? null : onRetry,
                icon: retrying
                    ? const SizedBox(
                        width: 16,
                        height: 16,
                        child: CircularProgressIndicator(strokeWidth: 2),
                      )
                    : const Icon(Icons.refresh),
                label: const Text('Reintentar'),
              ),
            ),
          ],
        ],
      ),
    );
  }
}

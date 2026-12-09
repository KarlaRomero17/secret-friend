import 'package:amigo_secreto/features/dashboard/application/dashboard_providers.dart';
import 'package:amigo_secreto/features/draws/application/draw_providers.dart';
import 'package:amigo_secreto/features/draws/data/repositories/draws_repository.dart';
import 'package:amigo_secreto/features/participants/application/participant_providers.dart';
import 'package:amigo_secreto/shared/widgets/primary_button.dart';
import 'package:amigo_secreto/shared/widgets/state_views.dart';
import 'package:go_router/go_router.dart';
import 'package:material_ui/material_ui.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';

class DrawConfirmationScreen extends ConsumerStatefulWidget {
  const DrawConfirmationScreen({super.key, required this.drawId});

  final int drawId;

  @override
  ConsumerState<DrawConfirmationScreen> createState() =>
      _DrawConfirmationScreenState();
}

class _DrawConfirmationScreenState
    extends ConsumerState<DrawConfirmationScreen> {
  bool _understood = false;
  bool _loading = false;
  String? _error;

  Future<void> _execute() async {
    setState(() {
      _loading = true;
      _error = null;
    });
    try {
      await ref.read(drawsRepositoryProvider).execute(widget.drawId);
      ref.invalidate(drawDetailProvider(widget.drawId));
      ref.invalidate(drawsListProvider);
      ref.invalidate(dashboardSummaryProvider);
      if (mounted) {
        context.go('/sorteos/${widget.drawId}/resultado');
      }
    } catch (error) {
      if (mounted) setState(() => _error = describeError(error));
    } finally {
      if (mounted) setState(() => _loading = false);
    }
  }

  @override
  Widget build(BuildContext context) {
    final drawAsync = ref.watch(drawDetailProvider(widget.drawId));
    final participantsAsync = ref.watch(participantsProvider(widget.drawId));

    return Scaffold(
      appBar: AppBar(title: const Text('Confirmar sorteo')),
      body: drawAsync.when(
        loading: () => const LoadingView(),
        error: (error, _) => ErrorView(message: describeError(error)),
        data: (draw) {
          final count =
              participantsAsync.value?.length ?? draw.participantsCount;
          final hasMinimum = count >= 3;

          return ListView(
            padding: const EdgeInsets.all(20),
            children: [
              Icon(
                Icons.casino_outlined,
                size: 52,
                color: Theme.of(context).colorScheme.primary,
              ),
              const SizedBox(height: 14),
              Text(
                '¿Lista para sortear «${draw.name}»?',
                textAlign: TextAlign.center,
                style: Theme.of(context).textTheme.titleLarge,
              ),
              const SizedBox(height: 10),
              const Text(
                'Se asignará a cada participante una persona a quien regalarle, respetando las exclusiones. '
                'Las asignaciones quedarán guardadas en el servidor y nadie —ni siquiera tú— podrá verlas en la app: '
                'cada quien recibirá la suya en privado por mensaje.',
                textAlign: TextAlign.center,
              ),
              const SizedBox(height: 20),
              if (_error != null) ...[
                ApiErrorBanner(message: _error!),
                const SizedBox(height: 14),
              ],
              AppCard(
                child: Column(
                  children: [
                    _SummaryRow(label: 'Participantes', value: '$count'),
                    _SummaryRow(
                      label: 'Mínimo requerido',
                      value: hasMinimum
                          ? 'Cumplido (3 o más)'
                          : 'Faltan (${3 - count})',
                    ),
                    _SummaryRow(
                      label: 'Estado',
                      value: draw.isDrawn ? 'Ya sorteado' : draw.label,
                    ),
                  ],
                ),
              ),
              if (!hasMinimum) ...[
                const SizedBox(height: 14),
                const ApiErrorBanner(
                  message: 'Agrega al menos 3 participantes antes de realizar el sorteo.',
                ),
              ],
              const SizedBox(height: 10),
              CheckboxListTile(
                value: _understood,
                onChanged: (value) =>
                    setState(() => _understood = value ?? false),
                title: const Text(
                  'Entiendo que las asignaciones serán privadas y que el sorteo se congelará.',
                ),
                controlAffinity: ListTileControlAffinity.leading,
              ),
              const SizedBox(height: 16),
              PrimaryButton(
                label: draw.isDrawn ? 'Ver resultado' : 'Realizar sorteo',
                icon: Icons.casino_outlined,
                loading: _loading,
                onPressed: (!hasMinimum || !_understood)
                    ? null
                    : draw.isDrawn
                    ? () => context.go('/sorteos/${widget.drawId}/resultado')
                    : _execute,
              ),
            ],
          );
        },
      ),
    );
  }
}

class DrawResultScreen extends ConsumerWidget {
  const DrawResultScreen({super.key, required this.drawId});

  final int drawId;

  @override
  Widget build(BuildContext context, WidgetRef ref) {
    final drawAsync = ref.watch(drawDetailProvider(drawId));
    final scheme = Theme.of(context).colorScheme;

    return Scaffold(
      appBar: AppBar(title: const Text('Resultado del sorteo')),
      body: drawAsync.when(
        loading: () => const LoadingView(),
        error: (error, _) => ErrorView(message: describeError(error)),
        data: (draw) {
          if (!draw.isDrawn) {
            return EmptyView(
              title: 'Este sorteo aún no se ha realizado',
              message: 'Confirma la participación mínima y realiza el sorteo.',
              actionLabel: 'Ir a confirmar',
              onAction: () => context.push('/sorteos/$drawId/sortear'),
            );
          }

          return ListView(
            padding: const EdgeInsets.all(24),
            children: [
              Center(
                child: Container(
                  width: 96,
                  height: 96,
                  decoration: BoxDecoration(
                    shape: BoxShape.circle,
                    color: scheme.secondary.withValues(alpha: 0.16),
                  ),
                  child: Icon(
                    Icons.card_giftcard,
                    size: 52,
                    color: scheme.secondary,
                  ),
                ),
              ),
              const SizedBox(height: 20),
              Text(
                '¡Sorteo realizado!',
                textAlign: TextAlign.center,
                style: Theme.of(context).textTheme.headlineSmall,
              ),
              const SizedBox(height: 10),
              const Text(
                'Las asignaciones quedaron guardadas de forma privada. '
                'Cada participante recibirá quién le corresponde únicamente en su teléfono.',
                textAlign: TextAlign.center,
              ),
              const SizedBox(height: 22),
              AppCard(
                child: Column(
                  children: [
                    _SummaryRow(
                      label: 'Participantes',
                      value: '${draw.participantsCount}',
                    ),
                    _SummaryRow(
                      label: 'Notificaciones registradas',
                      value: '${draw.notificationsCount}',
                    ),
                    const _SummaryRow(
                      label: 'Asignaciones visibles en la app',
                      value: 'Ninguna',
                    ),
                  ],
                ),
              ),
              const SizedBox(height: 14),
              const Text(
                'Las notificaciones se envían por el canal configurado (SMS por defecto, en simulación hasta activar la pasarela).',
                textAlign: TextAlign.center,
              ),
              const SizedBox(height: 24),
              PrimaryButton(
                label: 'Ir al inicio',
                icon: Icons.home_outlined,
                onPressed: () => context.go('/inicio'),
              ),
              const SizedBox(height: 12),
              OutlinedButton.icon(
                onPressed: () => context.go('/sorteos/$drawId'),
                icon: const Icon(Icons.arrow_back),
                label: const Text('Ver detalle del sorteo'),
              ),
            ],
          );
        },
      ),
    );
  }
}

class _SummaryRow extends StatelessWidget {
  const _SummaryRow({required this.label, required this.value});

  final String label;
  final String value;

  @override
  Widget build(BuildContext context) {
    return Padding(
      padding: const EdgeInsets.symmetric(vertical: 5),
      child: Row(
        children: [
          Expanded(child: Text(label)),
          Text(value, style: const TextStyle(fontWeight: FontWeight.w700)),
        ],
      ),
    );
  }
}

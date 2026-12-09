import 'package:amigo_secreto/features/participants/data/models/participant_item.dart';
import 'package:amigo_secreto/features/participants/data/repositories/participants_repository.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';

final participantsProvider = FutureProvider.autoDispose
    .family<List<ParticipantItem>, int>(
      (ref, drawId) => ref.watch(participantsRepositoryProvider).list(drawId),
    );

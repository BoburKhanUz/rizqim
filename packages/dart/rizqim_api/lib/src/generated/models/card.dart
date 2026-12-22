// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

import 'komitent.dart';
import 'local.dart';
import 'last_check.dart';

part 'card.g.dart';

@JsonSerializable()
class Card {
  const Card({
    required this.enabled,
    required this.ready,
    required this.commissionerTin,
    required this.komitent,
    required this.local,
    required this.lastCheck,
  });

  factory Card.fromJson(Map<String, Object?> json) => _$CardFromJson(json);

  final bool enabled;
  final bool ready;
  @JsonKey(name: 'commissioner_tin')
  final String? commissionerTin;
  final Komitent komitent;
  final Local local;
  @JsonKey(name: 'last_check')
  final LastCheck? lastCheck;

  Map<String, Object?> toJson() => _$CardToJson(this);
}

// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

part 'flags2.g.dart';

@JsonSerializable()
class Flags2 {
  const Flags2({
    required this.disputed,
    required this.farFromDropoff,
    required this.handoverPending,
    required this.returnPending,
    required this.unpaidOnline,
  });

  factory Flags2.fromJson(Map<String, Object?> json) => _$Flags2FromJson(json);

  final bool disputed;
  @JsonKey(name: 'far_from_dropoff')
  final bool farFromDropoff;
  @JsonKey(name: 'handover_pending')
  final bool handoverPending;
  @JsonKey(name: 'return_pending')
  final bool returnPending;
  @JsonKey(name: 'unpaid_online')
  final bool unpaidOnline;

  Map<String, Object?> toJson() => _$Flags2ToJson(this);
}

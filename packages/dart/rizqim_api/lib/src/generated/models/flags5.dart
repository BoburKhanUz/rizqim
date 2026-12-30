// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

part 'flags5.g.dart';

@JsonSerializable()
class Flags5 {
  const Flags5({
    required this.disputed,
    required this.farFromDropoff,
    required this.handoverPending,
    required this.returnPending,
    required this.unpaidOnline,
  });

  factory Flags5.fromJson(Map<String, Object?> json) => _$Flags5FromJson(json);

  final bool disputed;
  @JsonKey(name: 'far_from_dropoff')
  final bool farFromDropoff;
  @JsonKey(name: 'handover_pending')
  final bool handoverPending;
  @JsonKey(name: 'return_pending')
  final bool returnPending;
  @JsonKey(name: 'unpaid_online')
  final bool unpaidOnline;

  Map<String, Object?> toJson() => _$Flags5ToJson(this);
}

// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

part 'flags7.g.dart';

@JsonSerializable()
class Flags7 {
  const Flags7({
    required this.disputed,
    required this.farFromDropoff,
    required this.handoverPending,
    required this.returnPending,
    required this.unpaidOnline,
  });

  factory Flags7.fromJson(Map<String, Object?> json) => _$Flags7FromJson(json);

  final bool disputed;
  @JsonKey(name: 'far_from_dropoff')
  final bool farFromDropoff;
  @JsonKey(name: 'handover_pending')
  final bool handoverPending;
  @JsonKey(name: 'return_pending')
  final bool returnPending;
  @JsonKey(name: 'unpaid_online')
  final bool unpaidOnline;

  Map<String, Object?> toJson() => _$Flags7ToJson(this);
}

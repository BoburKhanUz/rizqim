// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

part 'data60.g.dart';

@JsonSerializable()
class Data60 {
  const Data60({
    required this.handoverUuid,
    required this.balance,
    required this.held,
  });

  factory Data60.fromJson(Map<String, Object?> json) => _$Data60FromJson(json);

  @JsonKey(name: 'handover_uuid')
  final String handoverUuid;
  final String balance;
  final String held;

  Map<String, Object?> toJson() => _$Data60ToJson(this);
}

// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

part 'data41.g.dart';

@JsonSerializable()
class Data41 {
  const Data41({
    required this.handoverUuid,
    required this.balance,
    required this.held,
  });

  factory Data41.fromJson(Map<String, Object?> json) => _$Data41FromJson(json);

  @JsonKey(name: 'handover_uuid')
  final String handoverUuid;
  final String balance;
  final String held;

  Map<String, Object?> toJson() => _$Data41ToJson(this);
}

// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

part 'data59.g.dart';

@JsonSerializable()
class Data59 {
  const Data59({required this.handoverUuid, required this.balance});

  factory Data59.fromJson(Map<String, Object?> json) => _$Data59FromJson(json);

  @JsonKey(name: 'handover_uuid')
  final String handoverUuid;
  final String balance;

  Map<String, Object?> toJson() => _$Data59ToJson(this);
}

// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

import 'start_kind.dart';

part 'start.g.dart';

@JsonSerializable()
class Start {
  const Start({required this.kind, required this.storeUuid});

  factory Start.fromJson(Map<String, Object?> json) => _$StartFromJson(json);

  final StartKind kind;
  @JsonKey(name: 'store_uuid')
  final String? storeUuid;

  Map<String, Object?> toJson() => _$StartToJson(this);
}

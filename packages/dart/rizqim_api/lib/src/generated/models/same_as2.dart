// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

part 'same_as2.g.dart';

@JsonSerializable()
class SameAs2 {
  const SameAs2({
    required this.uuid,
    required this.receivedAt,
    required this.createdBy,
  });

  factory SameAs2.fromJson(Map<String, Object?> json) =>
      _$SameAs2FromJson(json);

  final String uuid;
  @JsonKey(name: 'received_at')
  final String receivedAt;
  @JsonKey(name: 'created_by')
  final String? createdBy;

  Map<String, Object?> toJson() => _$SameAs2ToJson(this);
}

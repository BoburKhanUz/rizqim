// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

part 'same_as.g.dart';

@JsonSerializable()
class SameAs {
  const SameAs({
    required this.uuid,
    required this.receivedAt,
    required this.createdBy,
  });

  factory SameAs.fromJson(Map<String, Object?> json) => _$SameAsFromJson(json);

  final String uuid;
  @JsonKey(name: 'received_at')
  final String receivedAt;
  @JsonKey(name: 'created_by')
  final String? createdBy;

  Map<String, Object?> toJson() => _$SameAsToJson(this);
}

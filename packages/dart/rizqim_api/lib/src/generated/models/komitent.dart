// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

part 'komitent.g.dart';

@JsonSerializable()
class Komitent {
  const Komitent({
    required this.status,
    required this.checkedAt,
    required this.detail,
  });

  factory Komitent.fromJson(Map<String, Object?> json) =>
      _$KomitentFromJson(json);

  final String? status;
  @JsonKey(name: 'checked_at')
  final String? checkedAt;
  final String? detail;

  Map<String, Object?> toJson() => _$KomitentToJson(this);
}

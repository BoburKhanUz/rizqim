// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

part 'shifts8.g.dart';

@JsonSerializable()
class Shifts8 {
  const Shifts8({
    required this.uuid,
    required this.zNumber,
    required this.status,
  });

  factory Shifts8.fromJson(Map<String, Object?> json) =>
      _$Shifts8FromJson(json);

  final String uuid;
  @JsonKey(name: 'z_number')
  final int? zNumber;
  final String status;

  Map<String, Object?> toJson() => _$Shifts8ToJson(this);
}

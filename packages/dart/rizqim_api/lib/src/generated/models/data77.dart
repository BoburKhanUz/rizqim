// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

part 'data77.g.dart';

@JsonSerializable()
class Data77 {
  const Data77({required this.awayUntil});

  factory Data77.fromJson(Map<String, Object?> json) => _$Data77FromJson(json);

  @JsonKey(name: 'away_until')
  final String? awayUntil;

  Map<String, Object?> toJson() => _$Data77ToJson(this);
}

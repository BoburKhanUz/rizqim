// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

part 'data55.g.dart';

@JsonSerializable()
class Data55 {
  const Data55({required this.awayUntil});

  factory Data55.fromJson(Map<String, Object?> json) => _$Data55FromJson(json);

  @JsonKey(name: 'away_until')
  final String? awayUntil;

  Map<String, Object?> toJson() => _$Data55ToJson(this);
}

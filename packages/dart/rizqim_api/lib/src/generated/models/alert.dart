// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

part 'alert.g.dart';

@JsonSerializable()
class Alert {
  const Alert({required this.ready, required this.awayUntil});

  factory Alert.fromJson(Map<String, Object?> json) => _$AlertFromJson(json);

  final bool ready;
  @JsonKey(name: 'away_until')
  final String? awayUntil;

  Map<String, Object?> toJson() => _$AlertToJson(this);
}

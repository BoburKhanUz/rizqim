// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

part 'data571.g.dart';

@JsonSerializable()
class Data571 {
  const Data571({required this.alertReadyAt});

  factory Data571.fromJson(Map<String, Object?> json) =>
      _$Data571FromJson(json);

  @JsonKey(name: 'alert_ready_at')
  final String alertReadyAt;

  Map<String, Object?> toJson() => _$Data571ToJson(this);
}

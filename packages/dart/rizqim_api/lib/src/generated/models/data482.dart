// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

part 'data482.g.dart';

@JsonSerializable()
class Data482 {
  const Data482({required this.alertReadyAt});

  factory Data482.fromJson(Map<String, Object?> json) =>
      _$Data482FromJson(json);

  @JsonKey(name: 'alert_ready_at')
  final String alertReadyAt;

  Map<String, Object?> toJson() => _$Data482ToJson(this);
}

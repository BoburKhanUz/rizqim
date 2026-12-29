// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

part 'data520.g.dart';

@JsonSerializable()
class Data520 {
  const Data520({required this.alertReadyAt});

  factory Data520.fromJson(Map<String, Object?> json) =>
      _$Data520FromJson(json);

  @JsonKey(name: 'alert_ready_at')
  final String alertReadyAt;

  Map<String, Object?> toJson() => _$Data520ToJson(this);
}

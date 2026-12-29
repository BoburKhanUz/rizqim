// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

part 'data496.g.dart';

@JsonSerializable()
class Data496 {
  const Data496({required this.alertReadyAt});

  factory Data496.fromJson(Map<String, Object?> json) =>
      _$Data496FromJson(json);

  @JsonKey(name: 'alert_ready_at')
  final String alertReadyAt;

  Map<String, Object?> toJson() => _$Data496ToJson(this);
}

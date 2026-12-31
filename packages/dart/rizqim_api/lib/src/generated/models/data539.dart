// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

part 'data539.g.dart';

@JsonSerializable()
class Data539 {
  const Data539({required this.alertReadyAt});

  factory Data539.fromJson(Map<String, Object?> json) =>
      _$Data539FromJson(json);

  @JsonKey(name: 'alert_ready_at')
  final String alertReadyAt;

  Map<String, Object?> toJson() => _$Data539ToJson(this);
}

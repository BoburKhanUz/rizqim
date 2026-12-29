// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

part 'data504.g.dart';

@JsonSerializable()
class Data504 {
  const Data504({required this.sendAt, required this.devices});

  factory Data504.fromJson(Map<String, Object?> json) =>
      _$Data504FromJson(json);

  @JsonKey(name: 'send_at')
  final String sendAt;
  final int devices;

  Map<String, Object?> toJson() => _$Data504ToJson(this);
}

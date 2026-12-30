// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

part 'data526.g.dart';

@JsonSerializable()
class Data526 {
  const Data526({required this.sendAt, required this.devices});

  factory Data526.fromJson(Map<String, Object?> json) =>
      _$Data526FromJson(json);

  @JsonKey(name: 'send_at')
  final String sendAt;
  final int devices;

  Map<String, Object?> toJson() => _$Data526ToJson(this);
}

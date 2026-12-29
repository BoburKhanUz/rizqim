// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

part 'data502.g.dart';

@JsonSerializable()
class Data502 {
  const Data502({required this.sendAt, required this.devices});

  factory Data502.fromJson(Map<String, Object?> json) =>
      _$Data502FromJson(json);

  @JsonKey(name: 'send_at')
  final String sendAt;
  final int devices;

  Map<String, Object?> toJson() => _$Data502ToJson(this);
}

// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

part 'data570.g.dart';

@JsonSerializable()
class Data570 {
  const Data570({required this.sendAt, required this.devices});

  factory Data570.fromJson(Map<String, Object?> json) =>
      _$Data570FromJson(json);

  @JsonKey(name: 'send_at')
  final String sendAt;
  final int devices;

  Map<String, Object?> toJson() => _$Data570ToJson(this);
}

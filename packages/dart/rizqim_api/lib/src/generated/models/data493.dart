// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

part 'data493.g.dart';

@JsonSerializable()
class Data493 {
  const Data493({required this.serverTime});

  factory Data493.fromJson(Map<String, Object?> json) =>
      _$Data493FromJson(json);

  @JsonKey(name: 'server_time')
  final String serverTime;

  Map<String, Object?> toJson() => _$Data493ToJson(this);
}

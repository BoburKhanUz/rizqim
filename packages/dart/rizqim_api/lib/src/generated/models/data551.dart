// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

part 'data551.g.dart';

@JsonSerializable()
class Data551 {
  const Data551({required this.serverTime});

  factory Data551.fromJson(Map<String, Object?> json) =>
      _$Data551FromJson(json);

  @JsonKey(name: 'server_time')
  final String serverTime;

  Map<String, Object?> toJson() => _$Data551ToJson(this);
}

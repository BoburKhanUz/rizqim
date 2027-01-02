// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

part 'data569.g.dart';

@JsonSerializable()
class Data569 {
  const Data569({required this.serverTime});

  factory Data569.fromJson(Map<String, Object?> json) =>
      _$Data569FromJson(json);

  @JsonKey(name: 'server_time')
  final String serverTime;

  Map<String, Object?> toJson() => _$Data569ToJson(this);
}

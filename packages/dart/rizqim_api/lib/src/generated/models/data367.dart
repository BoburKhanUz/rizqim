// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

part 'data367.g.dart';

@JsonSerializable()
class Data367 {
  const Data367({required this.requestId, required this.claimed});

  factory Data367.fromJson(Map<String, Object?> json) =>
      _$Data367FromJson(json);

  @JsonKey(name: 'request_id')
  final String requestId;
  final bool claimed;

  Map<String, Object?> toJson() => _$Data367ToJson(this);
}

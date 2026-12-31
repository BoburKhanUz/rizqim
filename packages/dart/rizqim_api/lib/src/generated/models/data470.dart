// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

part 'data470.g.dart';

@JsonSerializable()
class Data470 {
  const Data470({required this.requestId});

  factory Data470.fromJson(Map<String, Object?> json) =>
      _$Data470FromJson(json);

  @JsonKey(name: 'request_id')
  final String requestId;

  Map<String, Object?> toJson() => _$Data470ToJson(this);
}

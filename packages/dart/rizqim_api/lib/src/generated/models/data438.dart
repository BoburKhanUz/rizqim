// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

part 'data438.g.dart';

@JsonSerializable()
class Data438 {
  const Data438({required this.requestId});

  factory Data438.fromJson(Map<String, Object?> json) =>
      _$Data438FromJson(json);

  @JsonKey(name: 'request_id')
  final String requestId;

  Map<String, Object?> toJson() => _$Data438ToJson(this);
}

// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

part 'data446.g.dart';

@JsonSerializable()
class Data446 {
  const Data446({required this.requestId});

  factory Data446.fromJson(Map<String, Object?> json) =>
      _$Data446FromJson(json);

  @JsonKey(name: 'request_id')
  final String requestId;

  Map<String, Object?> toJson() => _$Data446ToJson(this);
}

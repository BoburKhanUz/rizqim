// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

part 'data472.g.dart';

@JsonSerializable()
class Data472 {
  const Data472({required this.requestId});

  factory Data472.fromJson(Map<String, Object?> json) =>
      _$Data472FromJson(json);

  @JsonKey(name: 'request_id')
  final String requestId;

  Map<String, Object?> toJson() => _$Data472ToJson(this);
}

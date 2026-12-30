// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

part 'data456.g.dart';

@JsonSerializable()
class Data456 {
  const Data456({required this.requestId});

  factory Data456.fromJson(Map<String, Object?> json) =>
      _$Data456FromJson(json);

  @JsonKey(name: 'request_id')
  final String requestId;

  Map<String, Object?> toJson() => _$Data456ToJson(this);
}

// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

import 'data197.dart';

part 'data198.g.dart';

@JsonSerializable()
class Data198 {
  const Data198({
    required this.data,
    required this.limit,
    required this.totalLimit,
    required this.collecting,
  });

  factory Data198.fromJson(Map<String, Object?> json) =>
      _$Data198FromJson(json);

  final List<Data197> data;
  final int limit;
  @JsonKey(name: 'total_limit')
  final int totalLimit;
  final bool collecting;

  Map<String, Object?> toJson() => _$Data198ToJson(this);
}

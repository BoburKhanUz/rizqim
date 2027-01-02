// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

import 'data217.dart';

part 'data218.g.dart';

@JsonSerializable()
class Data218 {
  const Data218({
    required this.data,
    required this.limit,
    required this.totalLimit,
    required this.collecting,
  });

  factory Data218.fromJson(Map<String, Object?> json) =>
      _$Data218FromJson(json);

  final List<Data217> data;
  final int limit;
  @JsonKey(name: 'total_limit')
  final int totalLimit;
  final bool collecting;

  Map<String, Object?> toJson() => _$Data218ToJson(this);
}

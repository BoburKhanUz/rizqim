// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

import 'data170.dart';

part 'data171.g.dart';

@JsonSerializable()
class Data171 {
  const Data171({
    required this.currentPage,
    required this.data,
    required this.perPage,
    required this.total,
    required this.lastPage,
  });

  factory Data171.fromJson(Map<String, Object?> json) =>
      _$Data171FromJson(json);

  @JsonKey(name: 'current_page')
  final int currentPage;
  final List<Data170> data;
  @JsonKey(name: 'per_page')
  final int perPage;
  final int total;
  @JsonKey(name: 'last_page')
  final int lastPage;

  Map<String, Object?> toJson() => _$Data171ToJson(this);
}

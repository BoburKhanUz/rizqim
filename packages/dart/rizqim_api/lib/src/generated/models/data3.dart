// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

import 'places.dart';
import 'counts.dart';

part 'data3.g.dart';

@JsonSerializable()
class Data3 {
  const Data3({
    required this.places,
    required this.counts,
    required this.total,
    required this.page,
    required this.hasMore,
  });

  factory Data3.fromJson(Map<String, Object?> json) => _$Data3FromJson(json);

  final List<Places> places;
  final Counts counts;
  final int total;
  final int page;
  @JsonKey(name: 'has_more')
  final bool hasMore;

  Map<String, Object?> toJson() => _$Data3ToJson(this);
}

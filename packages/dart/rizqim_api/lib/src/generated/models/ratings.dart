// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

import 'series2.dart';

part 'ratings.g.dart';

@JsonSerializable()
class Ratings {
  const Ratings({
    required this.basis,
    required this.count,
    required this.average,
    required this.distribution,
    required this.series,
  });

  factory Ratings.fromJson(Map<String, Object?> json) =>
      _$RatingsFromJson(json);

  final String basis;
  final int count;
  final String? average;
  final List<int> distribution;
  final List<Series2> series;

  Map<String, Object?> toJson() => _$RatingsToJson(this);
}

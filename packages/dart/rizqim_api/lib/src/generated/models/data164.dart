// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

import 'links7.dart';
import 'counts5.dart';
import 'totals2.dart';

part 'data164.g.dart';

@JsonSerializable()
class Data164 {
  const Data164({
    required this.links,
    required this.counts,
    required this.totals,
    required this.collecting,
  });

  factory Data164.fromJson(Map<String, Object?> json) =>
      _$Data164FromJson(json);

  final Links7 links;
  final Counts5 counts;
  final Totals2 totals;
  final bool collecting;

  Map<String, Object?> toJson() => _$Data164ToJson(this);
}

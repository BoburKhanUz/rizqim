// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

import 'links6.dart';
import 'counts5.dart';
import 'totals2.dart';

part 'data153.g.dart';

@JsonSerializable()
class Data153 {
  const Data153({
    required this.links,
    required this.counts,
    required this.totals,
    required this.collecting,
  });

  factory Data153.fromJson(Map<String, Object?> json) =>
      _$Data153FromJson(json);

  final Links6 links;
  final Counts5 counts;
  final Totals2 totals;
  final bool collecting;

  Map<String, Object?> toJson() => _$Data153ToJson(this);
}

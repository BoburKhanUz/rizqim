// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

import 'links7.dart';
import 'counts5.dart';
import 'totals2.dart';

part 'data206.g.dart';

@JsonSerializable()
class Data206 {
  const Data206({
    required this.links,
    required this.counts,
    required this.totals,
    required this.collecting,
  });

  factory Data206.fromJson(Map<String, Object?> json) =>
      _$Data206FromJson(json);

  final Links7 links;
  final Counts5 counts;
  final Totals2 totals;
  final bool collecting;

  Map<String, Object?> toJson() => _$Data206ToJson(this);
}

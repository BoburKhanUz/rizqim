// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

part 'table2.g.dart';

@JsonSerializable()
class Table2 {
  const Table2({required this.km, required this.fee, required this.reachable});

  factory Table2.fromJson(Map<String, Object?> json) => _$Table2FromJson(json);

  final int km;
  final String fee;
  final bool? reachable;

  Map<String, Object?> toJson() => _$Table2ToJson(this);
}

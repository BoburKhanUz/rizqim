// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

part 'table.g.dart';

@JsonSerializable()
class Table {
  const Table({required this.km, required this.fee, required this.reachable});

  factory Table.fromJson(Map<String, Object?> json) => _$TableFromJson(json);

  final int km;
  final String fee;
  final bool? reachable;

  Map<String, Object?> toJson() => _$TableToJson(this);
}

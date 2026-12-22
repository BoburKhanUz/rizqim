// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

import 'package2.dart';
import 'hall2.dart';
import 'extra2.dart';

part 'mxik3.g.dart';

@JsonSerializable()
class Mxik3 {
  const Mxik3({required this.package, required this.hall, required this.extra});

  factory Mxik3.fromJson(Map<String, Object?> json) => _$Mxik3FromJson(json);

  final Package2 package;
  final Hall2 hall;
  final Extra2 extra;

  Map<String, Object?> toJson() => _$Mxik3ToJson(this);
}

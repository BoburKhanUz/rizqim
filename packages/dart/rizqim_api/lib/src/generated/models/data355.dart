// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

import 'menu_import_status.dart';
import 'photos8.dart';
import 'paper2.dart';
import 'same_as2.dart';
import 'lines32.dart';
import 'result8.dart';

part 'data355.g.dart';

@JsonSerializable()
class Data355 {
  const Data355({
    required this.id,
    required this.status,
    required this.branchId,
    required this.createdAt,
    required this.seesMoney,
    required this.photos,
    required this.paper,
    required this.total,
    required this.sameAs,
    required this.lines,
    required this.linesMax,
    required this.linesCut,
    required this.result,
  });

  factory Data355.fromJson(Map<String, Object?> json) =>
      _$Data355FromJson(json);

  final int id;
  final MenuImportStatus status;
  @JsonKey(name: 'branch_id')
  final int branchId;
  @JsonKey(name: 'created_at')
  final String createdAt;
  @JsonKey(name: 'sees_money')
  final bool seesMoney;
  final List<Photos8> photos;
  final Paper2 paper;
  final String total;
  @JsonKey(name: 'same_as')
  final SameAs2? sameAs;
  final List<Lines32> lines;
  @JsonKey(name: 'lines_max')
  final int linesMax;
  @JsonKey(name: 'lines_cut')
  final int linesCut;
  final Result8? result;

  Map<String, Object?> toJson() => _$Data355ToJson(this);
}

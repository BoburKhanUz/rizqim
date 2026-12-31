// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

import 'menu_import_status.dart';
import 'photos11.dart';
import 'paper6.dart';
import 'same_as5.dart';
import 'lines36.dart';
import 'result11.dart';

part 'data358.g.dart';

@JsonSerializable()
class Data358 {
  const Data358({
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

  factory Data358.fromJson(Map<String, Object?> json) =>
      _$Data358FromJson(json);

  final int id;
  final MenuImportStatus status;
  @JsonKey(name: 'branch_id')
  final int branchId;
  @JsonKey(name: 'created_at')
  final String createdAt;
  @JsonKey(name: 'sees_money')
  final bool seesMoney;
  final List<Photos11> photos;
  final Paper6 paper;
  final String total;
  @JsonKey(name: 'same_as')
  final SameAs5? sameAs;
  final List<Lines36> lines;
  @JsonKey(name: 'lines_max')
  final int linesMax;
  @JsonKey(name: 'lines_cut')
  final int linesCut;
  final Result11? result;

  Map<String, Object?> toJson() => _$Data358ToJson(this);
}

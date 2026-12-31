// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

import 'menu_import_status.dart';
import 'photos10.dart';
import 'paper4.dart';
import 'same_as4.dart';
import 'lines34.dart';
import 'result10.dart';

part 'data357.g.dart';

@JsonSerializable()
class Data357 {
  const Data357({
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

  factory Data357.fromJson(Map<String, Object?> json) =>
      _$Data357FromJson(json);

  final int id;
  final MenuImportStatus status;
  @JsonKey(name: 'branch_id')
  final int branchId;
  @JsonKey(name: 'created_at')
  final String createdAt;
  @JsonKey(name: 'sees_money')
  final bool seesMoney;
  final List<Photos10> photos;
  final Paper4 paper;
  final String total;
  @JsonKey(name: 'same_as')
  final SameAs4? sameAs;
  final List<Lines34> lines;
  @JsonKey(name: 'lines_max')
  final int linesMax;
  @JsonKey(name: 'lines_cut')
  final int linesCut;
  final Result10? result;

  Map<String, Object?> toJson() => _$Data357ToJson(this);
}

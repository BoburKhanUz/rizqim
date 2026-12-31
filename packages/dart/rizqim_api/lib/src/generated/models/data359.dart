// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

import 'menu_import_status.dart';
import 'photos12.dart';
import 'paper7.dart';
import 'same_as6.dart';
import 'lines37.dart';
import 'result12.dart';

part 'data359.g.dart';

@JsonSerializable()
class Data359 {
  const Data359({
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

  factory Data359.fromJson(Map<String, Object?> json) =>
      _$Data359FromJson(json);

  final int id;
  final MenuImportStatus status;
  @JsonKey(name: 'branch_id')
  final int branchId;
  @JsonKey(name: 'created_at')
  final String createdAt;
  @JsonKey(name: 'sees_money')
  final bool seesMoney;
  final List<Photos12> photos;
  final Paper7 paper;
  final String total;
  @JsonKey(name: 'same_as')
  final SameAs6? sameAs;
  final List<Lines37> lines;
  @JsonKey(name: 'lines_max')
  final int linesMax;
  @JsonKey(name: 'lines_cut')
  final int linesCut;
  final Result12? result;

  Map<String, Object?> toJson() => _$Data359ToJson(this);
}

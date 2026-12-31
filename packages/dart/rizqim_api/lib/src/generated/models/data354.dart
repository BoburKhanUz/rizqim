// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

import 'menu_import_status.dart';
import 'photos7.dart';
import 'paper.dart';
import 'same_as.dart';
import 'lines31.dart';
import 'result7.dart';

part 'data354.g.dart';

@JsonSerializable()
class Data354 {
  const Data354({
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

  factory Data354.fromJson(Map<String, Object?> json) =>
      _$Data354FromJson(json);

  final int id;
  final MenuImportStatus status;
  @JsonKey(name: 'branch_id')
  final int branchId;
  @JsonKey(name: 'created_at')
  final String createdAt;
  @JsonKey(name: 'sees_money')
  final bool seesMoney;
  final List<Photos7> photos;
  final Paper paper;
  final String total;
  @JsonKey(name: 'same_as')
  final SameAs? sameAs;
  final List<Lines31> lines;
  @JsonKey(name: 'lines_max')
  final int linesMax;
  @JsonKey(name: 'lines_cut')
  final int linesCut;
  final Result7? result;

  Map<String, Object?> toJson() => _$Data354ToJson(this);
}

// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

import 'fiscal2.dart';
import 'card_modes.dart';
import 'checklist_items.dart';
import 'branches3.dart';

part 'data103.g.dart';

@JsonSerializable()
class Data103 {
  const Data103({
    required this.fiscal,
    required this.cardModes,
    required this.checklistItems,
    required this.branches,
  });

  factory Data103.fromJson(Map<String, Object?> json) =>
      _$Data103FromJson(json);

  final Fiscal2 fiscal;
  @JsonKey(name: 'card_modes')
  final List<CardModes> cardModes;
  @JsonKey(name: 'checklist_items')
  final List<ChecklistItems> checklistItems;
  final List<Branches3> branches;

  Map<String, Object?> toJson() => _$Data103ToJson(this);
}

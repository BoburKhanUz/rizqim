// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

part 'tender_changes3.g.dart';

@JsonSerializable()
class TenderChanges3 {
  const TenderChanges3({required this.count, required this.amount});

  factory TenderChanges3.fromJson(Map<String, Object?> json) =>
      _$TenderChanges3FromJson(json);

  final int count;
  final String amount;

  Map<String, Object?> toJson() => _$TenderChanges3ToJson(this);
}

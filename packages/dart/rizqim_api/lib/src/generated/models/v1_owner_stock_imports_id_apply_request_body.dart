// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

import 'paper5.dart';
import 'lines35.dart';

part 'v1_owner_stock_imports_id_apply_request_body.g.dart';

@JsonSerializable()
class V1OwnerStockImportsIdApplyRequestBody {
  const V1OwnerStockImportsIdApplyRequestBody({
    required this.lines,
    this.paper,
    this.seenJumps,
    this.seenSameAs,
  });

  factory V1OwnerStockImportsIdApplyRequestBody.fromJson(
    Map<String, Object?> json,
  ) => _$V1OwnerStockImportsIdApplyRequestBodyFromJson(json);

  final Paper5? paper;
  final List<Lines35> lines;
  @JsonKey(name: 'seen_jumps')
  final List<String>? seenJumps;
  @JsonKey(name: 'seen_same_as')
  final String? seenSameAs;

  Map<String, Object?> toJson() =>
      _$V1OwnerStockImportsIdApplyRequestBodyToJson(this);
}

// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

import 'items16.dart';
import 'prices5.dart';

part 'v1_owner_menu_imports_id_apply_request_body.g.dart';

@JsonSerializable()
class V1OwnerMenuImportsIdApplyRequestBody {
  const V1OwnerMenuImportsIdApplyRequestBody({
    required this.items,
    required this.prices,
  });

  factory V1OwnerMenuImportsIdApplyRequestBody.fromJson(
    Map<String, Object?> json,
  ) => _$V1OwnerMenuImportsIdApplyRequestBodyFromJson(json);

  final List<Items16> items;
  final List<Prices5> prices;

  Map<String, Object?> toJson() =>
      _$V1OwnerMenuImportsIdApplyRequestBodyToJson(this);
}

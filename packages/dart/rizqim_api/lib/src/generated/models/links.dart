// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

part 'links.g.dart';

@JsonSerializable()
class Links {
  const Links({
    required this.terms,
    required this.privacy,
    required this.deleteAccount,
    required this.support,
  });

  factory Links.fromJson(Map<String, Object?> json) => _$LinksFromJson(json);

  final String terms;
  final String privacy;
  @JsonKey(name: 'delete_account')
  final String deleteAccount;
  final String support;

  Map<String, Object?> toJson() => _$LinksToJson(this);
}

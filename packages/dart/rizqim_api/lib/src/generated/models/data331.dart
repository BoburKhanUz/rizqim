// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

import 'accounts2.dart';
import 'meta4.dart';

part 'data331.g.dart';

@JsonSerializable()
class Data331 {
  const Data331({required this.accounts, required this.meta});

  factory Data331.fromJson(Map<String, Object?> json) =>
      _$Data331FromJson(json);

  final List<Accounts2> accounts;
  final Meta4 meta;

  Map<String, Object?> toJson() => _$Data331ToJson(this);
}

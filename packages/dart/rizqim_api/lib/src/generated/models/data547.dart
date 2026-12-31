// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

import 'user37.dart';
import 'store10.dart';
import 'branches10.dart';
import 'linked_stores.dart';
import 'features.dart';
import 'alert.dart';
import 'app.dart';

part 'data547.g.dart';

@JsonSerializable()
class Data547 {
  const Data547({
    required this.user,
    required this.store,
    required this.branches,
    required this.linkedStores,
    required this.permissions,
    required this.features,
    required this.alert,
    required this.app,
    required this.serverTime,
  });

  factory Data547.fromJson(Map<String, Object?> json) =>
      _$Data547FromJson(json);

  final User37 user;
  final Store10 store;
  final List<Branches10> branches;
  @JsonKey(name: 'linked_stores')
  final List<LinkedStores> linkedStores;
  final List<String> permissions;
  final Features features;
  final Alert alert;
  final App app;
  @JsonKey(name: 'server_time')
  final String serverTime;

  Map<String, Object?> toJson() => _$Data547ToJson(this);
}

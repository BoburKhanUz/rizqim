// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data97.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data97 _$Data97FromJson(Map<String, dynamic> json) => Data97(
  branchId: (json['branch_id'] as num).toInt(),
  modules: Modules.fromJson(json['modules'] as Map<String, dynamic>),
  plans: (json['plans'] as List<dynamic>)
      .map((e) => e as List<dynamic>)
      .toList(),
);

Map<String, dynamic> _$Data97ToJson(Data97 instance) => <String, dynamic>{
  'branch_id': instance.branchId,
  'modules': instance.modules,
  'plans': instance.plans,
};

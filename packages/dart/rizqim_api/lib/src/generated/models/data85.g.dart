// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data85.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data85 _$Data85FromJson(Map<String, dynamic> json) => Data85(
  branchId: (json['branch_id'] as num).toInt(),
  modules: Modules.fromJson(json['modules'] as Map<String, dynamic>),
  plans: (json['plans'] as List<dynamic>)
      .map((e) => e as List<dynamic>)
      .toList(),
);

Map<String, dynamic> _$Data85ToJson(Data85 instance) => <String, dynamic>{
  'branch_id': instance.branchId,
  'modules': instance.modules,
  'plans': instance.plans,
};
